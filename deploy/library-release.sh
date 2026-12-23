#!/usr/bin/env bash
# Run on the server: bash library-release.sh VERSION     (VERSION is the full commit id of a published image)
# Backs up, starts the new version, waits for its health check, and goes back to the old version if it fails.
set -euo pipefail
umask 077
version=${1:?Give the version to release}
[[ "$version" =~ ^[0-9a-f]{40}$ ]] || { echo "VERSION must be a full 40-character commit id."; exit 2; }
project=${LIBRARY_DIR:-/docker/library}
here=$(cd "$(dirname "$0")" && pwd)
cd "$project"
# Docker prefers compose.yaml, which is the name used on the live server.
file=docker-compose.yml; [[ -f compose.yaml ]] && file=compose.yaml
grep -q 'LIBRARY_VERSION' "$file" || { echo "Replace $project/$file with docker-compose.yml from the repository first."; exit 1; }
app() { docker compose ps -q library; }
old=$(docker inspect --format '{{.Config.Image}}' "$(app)")
oldid=$(docker inspect --format '{{.Image}}' "$(app)")
docker tag "$oldid" library-previous:latest
image=ghcr.io/messe19/lightech:$version
docker pull -q "$image"

backup=/root/library-backup-$(date -u +%Y%m%d-%H%M%S); mkdir "$backup"
get() { docker exec "$(app)" printenv "$1"; }
docker run --rm --network "container:$(app)" -e MYSQL_PWD="$(get DB_PASSWORD)" mariadb:10.11 mariadb-dump --single-transaction \
  -h "$(get DB_HOST)" -P "$(get DB_PORT || echo 3306)" -u "$(get DB_USERNAME)" "$(get DB_DATABASE)" | gzip > "$backup/library.sql.gz"
docker exec "$(app)" tar -C /var/www/html/storage -cz resources thumbnails > "$backup/files.tgz"
cp .env "$file" "$backup/"; echo "$old" > "$backup/previous-image"
bash "$here/verify-backup.sh" "$backup/library.sql.gz" administrators resources
echo "Backup: $backup"

setversion() { sed -i '/^LIBRARY_VERSION=/d' .env; echo "LIBRARY_VERSION=$1" >> .env; }
healthy() { for _ in $(seq 60); do docker exec "$(app)" curl -fsS http://127.0.0.1/health >/dev/null 2>&1 && return 0; sleep 2; done; return 1; }
setversion "$version"
docker compose up -d
if healthy; then
  echo "$(date -u +%FT%TZ) library $version backup=$backup" >> /root/lightyears-releases.log
  echo "Released $version."
  exit 0
fi
docker compose logs --tail 40 library
echo "The new version is not healthy. Going back to $old."
docker tag library-previous:latest ghcr.io/messe19/lightech:previous
setversion previous
docker compose up -d
echo "If the database was changed, restore it with the steps in docs/DEPLOYMENT.md. Backup: $backup"
exit 1
