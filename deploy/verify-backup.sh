#!/usr/bin/env bash
# bash verify-backup.sh backup.sql.gz TABLE...    Loads the backup into a throwaway database and checks that the tables have rows.
set -euo pipefail
file=$(realpath "${1:?Give a .sql.gz file}"); shift
name=ly-verify-$$
docker run -d --rm --name "$name" -e MARIADB_ROOT_PASSWORD=verify -e MARIADB_DATABASE=v mariadb:10.11 >/dev/null
trap 'docker stop "$name" >/dev/null' EXIT
for _ in $(seq 60); do docker exec "$name" healthcheck.sh --connect --innodb_initialized >/dev/null 2>&1 && break; sleep 1; done
gunzip -c "$file" | docker exec -i "$name" mariadb -uroot -pverify v
for table in "$@"; do
  rows=$(docker exec "$name" mariadb -uroot -pverify -N -e "SELECT COUNT(*) FROM $table" v)
  echo "$table: $rows rows"; test "$rows" -gt 0
done
echo "The backup can be restored."
