#!/usr/bin/env bash
# Run on the LightYears VPS as root. Read-only unless --backup is specified.
set -euo pipefail
umask 077
app=moodle-szsh-moodle-1
db=moodle-szsh-mariadb-1
root=/var/www/html
case ${1:-} in ''|--backup) ;; *) exit 2 ;; esac
for service in "$app" "$db" traefik-traefik-1; do
    test "$(docker inspect --format '{{.State.Running}}' "$service")" = true
    docker inspect --format '{{.Name}} {{.Config.Image}}' "$service"
done
docker inspect --format '{{range .Mounts}}{{println .Destination .RW}}{{end}}' "$app" |
    grep -Fx '/var/www/html true'
web="$root"
if docker exec "$app" test -f "$root/public/local/lightyears/version.php"; then
    web="$root/public"
fi
docker exec "$app" test -f "$web/local/lightyears/version.php"
docker exec "$app" test -f "$root/admin/cli/upgrade.php"
docker exec "$app" stat -c '%n owner=%u:%g' "$web/local/lightyears"
docker exec -u www-data -w "$root" "$app" php -r '
    define("CLI_SCRIPT", true);
    require "config.php";
    if ($CFG->wwwroot !== "https://lightyears.tech" || $CFG->dbname !== "moodle" ||
            $CFG->version < 2025041400 || !empty($CFG->maintenance_enabled) ||
            file_exists($CFG->dataroot . "/climaintenance.html")) {
        fwrite(STDERR, "Unexpected site, database, version or maintenance state.\n");
        exit(1);
    }
    $installed = (int)get_config("local_lightyears", "version");
    echo "Moodle $CFG->release, installed LightYears $installed\n";
    if (!$installed || $installed >= 2026121600) exit(1);
'
docker exec -u www-data "$app" php "$root/admin/cli/upgrade.php" --is-pending
echo "Plugin location: $web/local/lightyears"
df -h /root
if [[ ${1:-} != --backup ]]; then exit 0; fi
dest=$(mktemp -d "/root/lightyears-$(date -u +%Y%m%d-%H%M%S)-XXXXXX")
echo "Backup location: $dest"
cd "$dest"
docker exec "$app" tar -C "$web/local" -czf - lightyears > lightyears-before.tgz
tar -tzf lightyears-before.tgz > files.txt
grep -Fx 'lightyears/version.php' files.txt
# The password stays in the database container and never appears in argv.
docker exec "$db" sh -eu -c '
    test "$MYSQL_DATABASE" = moodle
    export MYSQL_PWD="${MYSQL_ROOT_PASSWORD:?missing database credentials}"
    exec mariadb-dump --user=root --single-transaction --quick --skip-lock-tables --hex-blob "$MYSQL_DATABASE"
' | gzip > moodle.sql.gz
gzip -t moodle.sql.gz
gzip -dc moodle.sql.gz | grep -E '^CREATE TABLE .*local_lightyears_result' >/dev/null
sha256sum lightyears-before.tgz moodle.sql.gz > SHA256SUMS
sha256sum -c SHA256SUMS
echo 'Plugin and database backed up. No Moodle files were changed.'

