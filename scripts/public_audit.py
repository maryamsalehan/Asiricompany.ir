import json
import re
import urllib.request
import xml.etree.ElementTree as ET
from datetime import datetime, timezone
from pathlib import Path

BASE = "https://asiricompany.ir"
HEADERS = {"User-Agent": "ASIRI-Portfolio-Audit/1.0"}
TIMEOUT = 25

def get(url):
    request = urllib.request.Request(url, headers=HEADERS)
    with urllib.request.urlopen(request, timeout=TIMEOUT) as response:
        return response.read()

def clean_text(value):
    return re.sub(r"\\s+", " ", value or "").strip()

result = {
    "site": BASE,
    "collected_at_utc": datetime.now(timezone.utc).isoformat(),
    "source": "public website only",
    "note": "Contains public URLs and metadata only; no private WordPress data or source code.",
    "sitemaps": [],
    "pages": [],
    "products": [],
    "errors": []
}

# Discover common sitemap locations and collect public URLs.
for sitemap_url in (BASE + "/wp-sitemap.xml", BASE + "/sitemap_index.xml", BASE + "/sitemap.xml"):
    try:
        raw = get(sitemap_url)
        root = ET.fromstring(raw)
        result["sitemaps"].append(sitemap_url)
        for node in root.iter():
            if node.tag.endswith("}loc") and node.text:
                loc = node.text.strip()
                if loc not in result["pages"]:
                    result["pages"].append(loc)
        break
    except Exception as exc:
        result["errors"].append({"url": sitemap_url, "error": str(exc)[:240]})

# Read public WordPress REST API collections when enabled.
for collection, target in (("pages", "pages"), ("posts", "posts"), ("products", "products")):
    endpoint = f"{BASE}/wp-json/wp/v2/{collection}?per_page=100&_fields=link,date,slug,title"
    try:
        payload = json.loads(get(endpoint))
        for item in payload if isinstance(payload, list) else []:
            title = item.get("title", {})
            rendered = title.get("rendered", "") if isinstance(title, dict) else ""
            result[target].append({
                "title": clean_text(re.sub(r"<[^>]+>", "", rendered)),
                "url": item.get("link"),
                "slug": item.get("slug"),
                "date": item.get("date")
            })
    except Exception as exc:
        result["errors"].append({"url": endpoint, "error": str(exc)[:240]})

Path("data").mkdir(exist_ok=True)
Path("data/public-site-audit.json").write_text(
    json.dumps(result, ensure_ascii=False, indent=2) + "\\n",
    encoding="utf-8"
)
print(f"Saved public audit: {len(result['pages'])} sitemap URLs, "
      f"{len(result['products'])} products, {len(result['pages'])} pages.")
