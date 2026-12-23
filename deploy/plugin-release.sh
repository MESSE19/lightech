#!/usr/bin/env bash
# Run on the server: bash plugin-release.sh lightyears.tgz VERSION     (the archive holds the lightyears/ plugin folder)
# Backs up Moodle's database and the plugin, upgrades, checks, and restores both if anything fails.
set -euo pipefail
umask 077
archive=$(realpath "${1:?Give the plugin archive}"); version=${2:?Give the commit id}
app=moodle-szsh-moodle-1; db=moodle-szsh-mariadb-1
here=$(cd "$(dirname "$0")" && pwd)
dir=/var/lib/docker/volumes/moodle-szsh_moodle_data/_data/local
test -f "$dir/lightyears/version.php"
tar -tzf "$archive" | grep -x 'lightyears/version.php' >/dev/null
cli() { docker exec -u www-data "$app" php /var/www/html/admin/cli/"$@"; }
backup=/root/ly-backup-$(date -u +%Y%m%d-%H%M%S); mkdir "$backup"
work=$(mktemp -d); tar -C "$work" -xzf "$archive"
docker cp -q "$work/lightyears" "$app:/tmp/ly-check"
docker exec "$app" sh -c 'find /tmp/ly-check -name "*.php" -print0 | xargs -0 -n1 -P4 php -l >/dev/null'; docker exec "$app" rm -rf /tmp/ly-check

cli maintenance.php --enable
dump() { docker exec "$db" sh -c 'MYSQL_PWD="${MARIADB_ROOT_PASSWORD:-$MYSQL_ROOT_PASSWORD}" mariadb-dump --single-transaction -uroot moodle'; }
restore() {
  echo "Restoring the previous plugin and database."
  rm -rf "$dir/lightyears"; tar -C "$dir" -xzf "$backup/lightyears.tgz"
  gunzip -c "$backup/moodle.sql.gz" | docker exec -i "$db" sh -c 'MYSQL_PWD="${MARIADB_ROOT_PASSWORD:-$MYSQL_ROOT_PASSWORD}" mariadb -uroot moodle'
  cli purge_caches.php; cli maintenance.php --disable; echo "Restored from $backup"; exit 1
}
if ! dump | gzip > "$backup/moodle.sql.gz" || ! tar -C "$dir" -czf "$backup/lightyears.tgz" lightyears \
   || ! bash "$here/verify-backup.sh" "$backup/moodle.sql.gz" mdl_user mdl_course; then
  cli maintenance.php --disable; echo "The backup failed. Nothing was changed."; exit 1
fi
trap restore ERR
owner=$(stat -c %u:%g "$dir/lightyears")
rm -rf "$dir/lightyears"; cp -r "$work/lightyears" "$dir/"; chown -R "$owner" "$dir/lightyears"
cli upgrade.php --non-interactive
cli purge_caches.php
cli maintenance.php --disable
test "$(curl -s -o /dev/null -w '%{http_code}' https://lightyears.tech/)" = 200
trap - ERR
echo "$(date -u +%FT%TZ) plugin $version backup=$backup" >> /root/lightyears-releases.log
echo "Released plugin $version. Backup: $backup"
