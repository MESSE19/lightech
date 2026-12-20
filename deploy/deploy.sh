#!/usr/bin/env bash
# Deploy the upgraded LightYears portals to Hostinger over SSH (key-based login).
#
# Usage:
#   HOST=1.2.3.4 SSHUSER=u123456789 MOODLE_DIR=domains/lightyears.tech/moodle \
#   LMS_HOST=lightyears.tech SUB_ROOT=domains/lightyears.tech/public_html \
#   bash deploy/deploy.sh
#
# MOODLE_DIR : folder on the server that contains config.php and public/ (Moodle 5.x layout)
# SUB_ROOT   : folder where hPanel created the subdomain folders (teacher, family, ...)
set -euo pipefail
: "${HOST:?set HOST}"; : "${SSHUSER:?set SSHUSER}"; : "${MOODLE_DIR:?set MOODLE_DIR}"
: "${LMS_HOST:?set LMS_HOST}"; : "${SUB_ROOT:?set SUB_ROOT}"
PORT="${PORT:-65002}"
HERE="$(cd "$(dirname "$0")" && pwd)"
ROOT="$(cd "$HERE/.." && pwd)"
STAMP="$(date +%Y%m%d-%H%M%S)"
WORK="$(mktemp -d)"
SSH=(ssh -p "$PORT" "$SSHUSER@$HOST")

echo "Packaging plugin and subdomain entry files"
tar -C "$ROOT/moodle/public/local" -czf "$WORK/lightyears.tgz" lightyears
cp -r "$HERE/subdomains" "$WORK/subdomains"
find "$WORK/subdomains" -name index.php -exec sed -i "s#__LMS_HOST__#$LMS_HOST#" {} +
tar -C "$WORK" -czf "$WORK/subdomains.tgz" subdomains

echo "Uploading"
scp -P "$PORT" "$WORK/lightyears.tgz" "$WORK/subdomains.tgz" "$SSHUSER@$HOST:~/"

echo "Installing on the server"
"${SSH[@]}" bash -s -- "$MOODLE_DIR" "$SUB_ROOT" "$STAMP" <<'REMOTE'
set -euo pipefail
MOODLE_DIR="$1"; SUB_ROOT="$2"; STAMP="$3"
cd ~
test -f "$MOODLE_DIR/config.php" || { echo "No config.php in $MOODLE_DIR"; exit 1; }
mkdir -p ~/ly-backups
php "$MOODLE_DIR/admin/cli/maintenance.php" --enable
if [ -d "$MOODLE_DIR/public/local/lightyears" ]; then
  tar -C "$MOODLE_DIR/public/local" -czf ~/ly-backups/lightyears-$STAMP.tgz lightyears
  rm -rf "$MOODLE_DIR/public/local/lightyears"
fi
tar -C "$MOODLE_DIR/public/local" -xzf ~/lightyears.tgz
php "$MOODLE_DIR/admin/cli/upgrade.php" --non-interactive
php "$MOODLE_DIR/admin/cli/purge_caches.php"
php "$MOODLE_DIR/admin/cli/maintenance.php" --disable
mkdir -p ~/ly-sub && tar -C ~/ly-sub -xzf ~/subdomains.tgz
for d in ~/ly-sub/subdomains/*; do
  name="$(basename "$d")"
  mkdir -p "$SUB_ROOT/$name"
  cp "$d/index.php" "$d/.htaccess" "$SUB_ROOT/$name/"
done
rm -rf ~/ly-sub ~/lightyears.tgz ~/subdomains.tgz
echo "Server install finished. Backup: ~/ly-backups/lightyears-$STAMP.tgz"
REMOTE

echo "Checking redirects"
for r in teacher family learn student academy director; do
  printf '%-9s ' "$r"; curl -s -o /dev/null -w '%{http_code} -> %{redirect_url}\n' "https://$r.${LMS_HOST}/" || true
done
rm -rf "$WORK"
