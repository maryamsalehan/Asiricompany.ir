<?php
/**
 * Plugin Name: ASIRI Code Exporter
 * Description: Secure, manual export of selected Code Snippets to a private GitHub repository.
 * Version: 0.1.0
 * Author: ASIRI
 * Requires PHP: 7.4
 */

if (!defined('ABSPATH')) {
    exit;
}

final class ASIRI_Code_Exporter {
    const VERSION = '0.1.0';
    const OPTION = 'asiri_code_exporter_settings';
    const MAX_SNIPPETS = 100;
    const MAX_CODE_BYTES = 200000;

    public static function init() {
        add_action('admin_menu', array(__CLASS__, 'admin_menu'));
        add_action('admin_post_asiri_export_snippets', array(__CLASS__, 'handle_export'));
    }

    public static function admin_menu() {
        add_management_page(
            'ASIRI Code Exporter',
            'ASIRI Code Exporter',
            'manage_options',
            'asiri-code-exporter',
            array(__CLASS__, 'render_page')
        );
    }

    private static function config() {
        $settings = get_option(self::OPTION, array());
        return array(
            'owner'  => defined('ASIRI_GITHUB_OWNER') ? ASIRI_GITHUB_OWNER : '',
            'repo'   => defined('ASIRI_GITHUB_REPO') ? ASIRI_GITHUB_REPO : '',
            'branch' => defined('ASIRI_GITHUB_BRANCH') ? ASIRI_GITHUB_BRANCH : 'main',
            'token'  => defined('ASIRI_GITHUB_TOKEN') ? ASIRI_GITHUB_TOKEN : '',
        );
    }

    private static function snippets_table() {
        global $wpdb;
        return $wpdb->prefix . 'snippets';
    }

    private static function get_snippets() {
        global $wpdb;
        $table = self::snippets_table();
        $exists = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table)));
        if ($exists !== $table) {
            return new WP_Error('asiri_no_table', 'جدول افزونه Code Snippets پیدا نشد. ابتدا نصب و فعال بودن افزونه را بررسی کن.');
        }

        // Read-only query: this plugin never changes or executes snippet code.
        $rows = $wpdb->get_results(
            "SELECT id, name, code, scope, active FROM `{$table}` ORDER BY id ASC",
            ARRAY_A
        );

        if (!is_array($rows)) {
            return new WP_Error('asiri_read_failed', 'خواندن فهرست اسنیپت‌ها ناموفق بود.');
        }
        return $rows;
    }

    public static function render_page() {
        if (!current_user_can('manage_options')) {
            wp_die('دسترسی غیرمجاز');
        }

        $config = self::config();
        $rows = self::get_snippets();
        echo '<div class="wrap"><h1>ASIRI Code Exporter</h1>';
        echo '<p>فقط اسنیپت‌هایی که انتخاب می‌کنی به مخزن خصوصی GitHub فرستاده می‌شوند. کدها در این افزونه اجرا یا ویرایش نمی‌شوند.</p>';

        if (empty($config['owner']) || empty($config['repo']) || empty($config['token'])) {
            echo '<div class="notice notice-warning"><p>اتصال GitHub هنوز پیکربندی نشده است. راهنمای نصب را بخوان و مقادیر را فقط در wp-config.php قرار بده.</p></div>';
        } else {
            echo '<div class="notice notice-success"><p>تنظیمات اتصال GitHub پیدا شد. توکن نمایش داده نمی‌شود.</p></div>';
        }

        if (is_wp_error($rows)) {
            echo '<div class="notice notice-error"><p>' . esc_html($rows->get_error_message()) . '</p></div></div>';
            return;
        }

        if (isset($_GET['asiri_result'])) {
            $result = sanitize_key(wp_unslash($_GET['asiri_result']));
            $message = isset($_GET['asiri_message']) ? sanitize_text_field(wp_unslash($_GET['asiri_message'])) : '';
            $class = ($result === 'success') ? 'notice-success' : 'notice-error';
            echo '<div class="notice ' . esc_attr($class) . '"><p>' . esc_html($message) . '</p></div>';
        }

        if (!$rows) {
            echo '<p>هنوز اسنیپتی در جدول Code Snippets پیدا نشد.</p></div>';
            return;
        }

        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        echo '<input type="hidden" name="action" value="asiri_export_snippets">';
        wp_nonce_field('asiri_export_snippets_action', 'asiri_export_nonce');
        echo '<p><label><input type="checkbox" id="asiri-select-all"> انتخاب همه موارد نمایش‌داده‌شده</label></p>';
        echo '<table class="widefat striped"><thead><tr><th>انتخاب</th><th>ID</th><th>نام</th><th>Scope</th><th>وضعیت</th></tr></thead><tbody>';
        foreach ($rows as $row) {
            $id = absint($row['id']);
            echo '<tr>';
            echo '<td><input class="asiri-snippet-check" type="checkbox" name="snippet_ids[]" value="' . esc_attr($id) . '"></td>';
            echo '<td>' . esc_html($id) . '</td>';
            echo '<td>' . esc_html($row['name']) . '</td>';
            echo '<td>' . esc_html($row['scope']) . '</td>';
            echo '<td>' . (!empty($row['active']) ? 'فعال' : 'غیرفعال') . '</td>';
            echo '</tr>';
        }
        echo '</tbody></table>';
        echo '<p><button type="submit" class="button button-primary">ارسال موارد انتخاب‌شده به GitHub خصوصی</button></p>';
        echo '</form>';
        echo '<script>(function(){var all=document.getElementById("asiri-select-all");if(all){all.addEventListener("change",function(){document.querySelectorAll(".asiri-snippet-check").forEach(function(c){c.checked=all.checked;});});}})();</script>';
        echo '<p><strong>نکته امنیتی:</strong> پیش از انتخاب هر اسنیپت، مطمئن شو داخل آن رمز عبور، کلید API، اطلاعات مشتری یا داده شخصی وجود ندارد.</p>';
        echo '</div>';
    }

    private static function github_request($method, $path, $body = null) {
        $config = self::config();
        if (!$config['token'] || !$config['owner'] || !$config['repo']) {
            return new WP_Error('asiri_config_missing', 'تنظیمات GitHub ناقص است.');
        }

        $url = 'https://api.github.com/repos/' . rawurlencode($config['owner']) . '/' .
            rawurlencode($config['repo']) . '/contents/' . implode('/', array_map('rawurlencode', explode('/', $path)));

        $args = array(
            'method' => $method,
            'timeout' => 25,
            'redirection' => 0,
            'sslverify' => true,
            'headers' => array(
                'Accept' => 'application/vnd.github+json',
                'Authorization' => 'Bearer ' . $config['token'],
                'X-GitHub-Api-Version' => '2022-11-28',
                'User-Agent' => 'ASIRI-Code-Exporter/' . self::VERSION,
            ),
        );
        if ($body !== null) {
            $args['headers']['Content-Type'] = 'application/json';
            $args['body'] = wp_json_encode($body);
        }

        $response = wp_remote_request($url, $args);
        if (is_wp_error($response)) {
            return new WP_Error('asiri_github_http', 'ارتباط با GitHub برقرار نشد: ' . $response->get_error_message());
        }

        $status = (int) wp_remote_retrieve_response_code($response);
        $data = json_decode(wp_remote_retrieve_body($response), true);
        return array('status' => $status, 'data' => is_array($data) ? $data : array());
    }

    private static function push_file($path, $content, $message) {
        $config = self::config();
        $existing = self::github_request('GET', $path);
        $sha = '';

        if (is_wp_error($existing)) {
            return $existing;
        }
        if ($existing['status'] === 200 && !empty($existing['data']['sha'])) {
            $sha = sanitize_text_field($existing['data']['sha']);
        } elseif ($existing['status'] !== 404) {
            return new WP_Error('asiri_github_lookup', 'بررسی فایل مقصد در GitHub ناموفق بود (HTTP ' . $existing['status'] . ').');
        }

        $payload = array(
            'message' => $message,
            'content' => base64_encode($content),
            'branch' => $config['branch'],
        );
        if ($sha) {
            $payload['sha'] = $sha;
        }

        $saved = self::github_request('PUT', $path, $payload);
        if (is_wp_error($saved)) {
            return $saved;
        }
        if ($saved['status'] < 200 || $saved['status'] >= 300) {
            return new WP_Error('asiri_github_write', 'ثبت فایل در GitHub ناموفق بود (HTTP ' . $saved['status'] . '). سطح دسترسی توکن و نام مخزن را بررسی کن.');
        }
        return true;
    }

    public static function handle_export() {
        if (!current_user_can('manage_options')) {
            wp_die('دسترسی غیرمجاز', 403);
        }
        check_admin_referer('asiri_export_snippets_action', 'asiri_export_nonce');

        $ids = isset($_POST['snippet_ids']) ? array_map('absint', (array) wp_unslash($_POST['snippet_ids'])) : array();
        $ids = array_values(array_unique(array_filter($ids)));
        if (!$ids || count($ids) > self::MAX_SNIPPETS) {
            self::redirect_result('error', 'حداقل یک و حداکثر ' . self::MAX_SNIPPETS . ' اسنیپت انتخاب کن.');
        }

        $rows = self::get_snippets();
        if (is_wp_error($rows)) {
            self::redirect_result('error', $rows->get_error_message());
        }

        $selected = array();
        foreach ($rows as $row) {
            if (in_array(absint($row['id']), $ids, true)) {
                $selected[] = $row;
            }
        }
        if (count($selected) !== count($ids)) {
            self::redirect_result('error', 'برخی شناسه‌ها معتبر نبودند؛ صفحه را تازه‌سازی و دوباره انتخاب کن.');
        }

        $done = 0;
        foreach ($selected as $row) {
            $code = (string) $row['code'];
            if (strlen($code) > self::MAX_CODE_BYTES) {
                self::redirect_result('error', 'اسنیپت ' . absint($row['id']) . ' بیش از حد بزرگ است و ارسال نشد.');
            }
            $id = absint($row['id']);
            $slug = sanitize_title($row['name']);
            if (!$slug) {
                $slug = 'snippet';
            }
            $path = 'exports/code-snippets/' . $id . '-' . $slug . '.php.txt';
            $header = "ASIRI Code Snippets export\nID: " . $id . "\nName: " . sanitize_text_field($row['name']) .
                "\nScope: " . sanitize_text_field($row['scope']) . "\nActive: " . (!empty($row['active']) ? 'yes' : 'no') . "\n\n";
            $result = self::push_file($path, $header . $code, 'Archive Code Snippet #' . $id);
            if (is_wp_error($result)) {
                self::redirect_result('error', $result->get_error_message());
            }
            $done++;
        }

        self::redirect_result('success', $done . ' اسنیپت با موفقیت به مخزن خصوصی GitHub ارسال شد.');
    }

    private static function redirect_result($status, $message) {
        $url = add_query_arg(
            array(
                'page' => 'asiri-code-exporter',
                'asiri_result' => $status,
                'asiri_message' => rawurlencode($message),
            ),
            admin_url('tools.php')
        );
        wp_safe_redirect($url);
        exit;
    }
}

ASIRI_Code_Exporter::init();
