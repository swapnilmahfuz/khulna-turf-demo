#!/usr/bin/env bash
# Builds the release zip the Owner uploads to cPanel: the app WITH its vendor folder, without tests, .env or dev files.
# Usage: production/bin/make-release.sh v1.0.0 [output-dir]
set -euo pipefail
VERSION="${1:?usage: make-release.sh <version> [output-dir]}"
OUT="$(cd "${2:-.}" && pwd)"
HERE="$(cd "$(dirname "$0")/.." && pwd)"
STAGE="$(mktemp -d)"
trap 'rm -rf "$STAGE"' EXIT
APP="$STAGE/khulna-turf"
mkdir -p "$APP"

# 1. the tracked files only (git archive never includes .env, vendor or local junk)
git -C "$HERE" archive --format=tar HEAD . | tar -x -C "$APP"
rm -rf "$APP/tests" "$APP/phpunit.xml" "$APP/bin" "$APP/.env" "$APP/.env.production"

# 2. production packages only
(cd "$APP" && composer install --no-dev --optimize-autoloader --no-interaction --no-progress --prefer-dist -q 2>/dev/null)

find "$APP/vendor" -name .git -type d -prune -exec rm -rf {} + 2>/dev/null || true   # (packages installed from source carry their history)

# 3. empty writable folders the app needs
mkdir -p "$APP"/storage/{app/private,app/public,framework/cache/data,framework/sessions,framework/views,logs} "$APP/bootstrap/cache"
find "$APP/storage" "$APP/bootstrap/cache" -type f ! -name .gitignore -delete 2>/dev/null || true

# 4. if the host cannot point the domain at public/, this sends every request there
cat > "$APP/.htaccess" <<'HT'
# Fallback when the domain's document root is this folder instead of public/
<IfModule mod_rewrite.c>
    RewriteEngine On
    RewriteRule ^(.*)$ public/$1 [L]
</IfModule>
HT

# 5. the secret the installer asks for, and the version
head -c 24 /dev/urandom | od -An -tx1 | tr -d ' \n' > "$APP/INSTALL-KEY.txt"; echo >> "$APP/INSTALL-KEY.txt"
echo "$VERSION" > "$APP/VERSION"

# 6. zip
(cd "$STAGE" && zip -qr "$OUT/khulna-turf-$VERSION.zip" khulna-turf)
echo "$OUT/khulna-turf-$VERSION.zip"
