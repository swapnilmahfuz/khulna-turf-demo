#!/usr/bin/env bash
# Checks a release zip: the right files are in, the wrong ones are out, and the app starts.
set -euo pipefail
ZIP="$(readlink -f "${1:?usage: check-release.sh <zip>}")"
T="$(mktemp -d)"; trap 'rm -rf "$T"' EXIT
unzip -q "$ZIP" -d "$T"
A="$T/khulna-turf"
fail() { echo "RELEASE CHECK FAILED: $1" >&2; exit 1; }
for f in vendor/autoload.php public/install.php public/index.php INSTALL-KEY.txt VERSION .env.example artisan public/fonts/OFL-Barlow-LICENSE.txt public/fonts/OFL-DM-Sans-LICENSE.txt public/fonts/OFL-Manrope-LICENSE.txt public/js/nav.js public/uploads/.htaccess; do [ -e "$A/$f" ] || fail "missing $f"; done
for f in .env tests phpunit.xml node_modules bin .git; do [ ! -e "$A/$f" ] || fail "must not contain $f"; done
[ -z "$(find "$A/vendor" -name .git -type d -print -quit)" ] || fail "git history folders are inside vendor"
[ ! -e "$A/vendor/phpunit" ] || fail "dev packages (phpunit) are inside"
[ "$(wc -c < "$A/INSTALL-KEY.txt")" -ge 40 ] || fail "install key too short"
grep -rIl "BEGIN PRIVATE KEY\|GOOGLE_CLIENT_SECRET=.\+" "$A" --exclude-dir=vendor 2>/dev/null | grep -v ".env.example" && fail "a secret-looking file is inside" || true
(cd "$A" && php artisan --version >/dev/null) || fail "artisan does not start"
(cd "$A" && php -r 'require "vendor/autoload.php"; $i=new App\Support\Installer(getcwd()); exit($i->key()===null?1:0);') || fail "installer cannot find its key"
echo "release OK: $(cat "$A/VERSION") ($(du -h "$ZIP" | cut -f1))"
