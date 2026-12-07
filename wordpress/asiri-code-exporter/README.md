# ASIRI Code Exporter

A small WordPress admin plugin that manually archives selected snippets from the Code Snippets plugin to a private GitHub repository.

## Safety model

- Only users with the WordPress `manage_options` capability can access the page.
- Every export request is protected by a WordPress nonce.
- The plugin reads the Code Snippets table only. It does not execute, edit, activate, deactivate, or delete snippets.
- Only IDs explicitly selected in the admin screen are exported.
- GitHub credentials are read from PHP constants in `wp-config.php`; they are never stored in WordPress options or shown in the admin UI.
- TLS verification is enabled and HTTP redirects are disabled for GitHub API requests.
- Files are written with a `.php.txt` suffix so an archived snippet is not directly executable if downloaded into a web directory.

## Requirements

- WordPress
- Code Snippets plugin using its standard `{$wpdb->prefix}snippets` table
- PHP 7.4+
- A separate **private** GitHub repository

## 1. Create a private GitHub repository

Create a new repository, for example `asiri-source-code`, and set its visibility to **Private**. Do not use the public `Asiricompany.ir` portfolio repository for exported PHP snippets.

Create a GitHub fine-grained personal access token restricted to that one private repository, with **Contents: Read and write** permission. Do not grant Administration, Actions, or other permissions unless a later feature specifically requires them.

## 2. Configure wp-config.php

Add the following above the line that says `/* That's all, stop editing! */` in the WordPress `wp-config.php` file. Replace the example values with your own:

```php
define('ASIRI_GITHUB_OWNER', 'maryamsalehan');
define('ASIRI_GITHUB_REPO', 'asiri-source-code');
define('ASIRI_GITHUB_BRANCH', 'main');
define('ASIRI_GITHUB_TOKEN', 'PASTE_FINE_GRAINED_TOKEN_HERE');
```

Keep `wp-config.php` out of Git and never paste the token into a chat, issue, screenshot, public repository, or WordPress snippet. Use a token limited to the one private repository and rotate it if it is exposed.

## 3. Install

1. Download this plugin source file from the repository.
2. On the hosting File Manager, create `wp-content/plugins/asiri-code-exporter/`.
3. Upload `asiri-code-exporter.php` into that directory.
4. In WordPress Admin, open Plugins and activate **ASIRI Code Exporter**.
5. Open **Tools → ASIRI Code Exporter**.

## 4. Export selected snippets

Select only snippets that have been reviewed for secrets, API keys, passwords, customer data, and personal information. Click the export button. Files are created under:

`exports/code-snippets/<id>-<slug>.php.txt`

Re-exporting the same snippet updates its existing file in the configured branch.

## Current scope and limitations

Version 0.1.0 exports selected Code Snippets records only. It does not yet export Elementor templates, Elementor custom CSS/JS, theme files, plugin directories, media, or database content. It does not take screenshots. Those require separate, explicitly scoped exporters and review rules.

The plugin does not automatically schedule exports. Manual selection is intentional for the first version to reduce the risk of publishing secrets or unrelated code.

## Troubleshooting

- If the snippet table is not found, confirm Code Snippets is installed and active and uses the standard table name for the current WordPress table prefix.
- HTTP 401/403 usually indicates an invalid token or insufficient repository permissions.
- HTTP 404 during the initial lookup may mean the target repository/path does not exist yet; the plugin then attempts to create the file.
- Confirm that the target repository is private and that the configured owner, repository, and branch names are correct.
