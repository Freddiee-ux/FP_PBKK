#!/usr/bin/env bash
set -euo pipefail

API_BASE="${1:-https://antrenol.malaysiawest.cloudapp.azure.com/}"
OUT_DIR="${2:-build/frontend}"

case "$API_BASE" in
  */) ;;
  *) API_BASE="${API_BASE}/" ;;
esac

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
REPO_ROOT="$(cd "$SCRIPT_DIR/.." && pwd)"
PUBLIC_DIR="$REPO_ROOT/public"

if [[ "$OUT_DIR" != /* ]]; then
  TARGET_DIR="$REPO_ROOT/$OUT_DIR"
else
  TARGET_DIR="$OUT_DIR"
fi

rm -rf "$TARGET_DIR"
mkdir -p "$TARGET_DIR"

# Copy static frontend directories and files (exclude index.php, .htaccess, uploads/)
for dir in app assets; do
  if [ -d "$PUBLIC_DIR/$dir" ]; then
    cp -r "$PUBLIC_DIR/$dir" "$TARGET_DIR/$dir"
  fi
done

for file in credits.html favicon.ico favicon.svg names.json robots.txt share.jpg; do
  if [ -f "$PUBLIC_DIR/$file" ]; then
    cp "$PUBLIC_DIR/$file" "$TARGET_DIR/$file"
  fi
done

# Generate index.html from public/landing.html (inject <base href="/"> after viewport meta)
API_BASE_ENV="$API_BASE" python3 - "$PUBLIC_DIR/landing.html" "$TARGET_DIR/index.html" "$PUBLIC_DIR/app.html" "$TARGET_DIR/app.html" <<'PY'
import os
import re
import sys

landing_src, landing_dst, app_src, app_dst = sys.argv[1:5]
api_base = os.environ["API_BASE_ENV"]

with open(landing_src, "r", encoding="utf-8") as f:
    landing = f.read()
landing = re.sub(
    r'(<meta name="viewport"[^>]*>)',
    r'\1\n<base href="/">',
    landing,
    count=1,
)
with open(landing_dst, "w", encoding="utf-8", newline="\n") as f:
    f.write(landing)

with open(app_src, "r", encoding="utf-8") as f:
    app = f.read()
app = (
    app.replace("{{BASE_HREF}}", "/")
       .replace("{{API_BASE}}", api_base)
       .replace("{{CSRF_TOKEN}}", "")
       .replace("{{CSRF_HEADER}}", "X-CSRF-TOKEN")
)
with open(app_dst, "w", encoding="utf-8", newline="\n") as f:
    f.write(app)
PY

cat > "$TARGET_DIR/staticwebapp.config.json" <<'JSON'
{
  "navigationFallback": {
    "rewrite": "/app.html",
    "exclude": ["/assets/*", "/app/*", "/favicon.*", "/share.jpg", "/credits.html", "/names.json", "/robots.txt", "/index.html"]
  },
  "globalHeaders": {
    "X-Content-Type-Options": "nosniff",
    "Referrer-Policy": "strict-origin-when-cross-origin"
  }
}
JSON

echo "Built static frontend in $TARGET_DIR (API_BASE=$API_BASE)"
