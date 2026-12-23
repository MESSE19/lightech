#!/usr/bin/env bash
# Tests the built image (library:test) with a real MariaDB. Needs Docker.
set -euo pipefail
cd "$(dirname "$0")/../.."
net=lyimage
cleanup() { docker rm -f ly-db ly-app >/dev/null 2>&1 || true; docker network rm $net >/dev/null 2>&1 || true; }
note() { echo "::error title=Image test::line $1%0A$(docker logs --tail 25 ly-app 2>&1 | sed 's/%/%25/g' | awk '{printf "%s%%0A", $0}')"; }
trap 'code=$?; [[ $code == 0 ]] || note "${at:-?}"; cleanup' EXIT
trap 'at=$LINENO' ERR
cleanup
docker network create $net >/dev/null
docker run -d --name ly-db --network $net -e MARIADB_ROOT_PASSWORD=test -e MARIADB_DATABASE=library mariadb:10.11 >/dev/null
env=(-e DB_CONNECTION=mysql -e DB_HOST=ly-db -e DB_DATABASE=library -e DB_USERNAME=root -e DB_PASSWORD=test)
db() { docker exec -i ly-db mariadb -h127.0.0.1 -uroot -ptest library "$@"; }
for _ in $(seq 60); do db -e 'SELECT 1' >/dev/null 2>&1 && break; sleep 1; done
start() { docker rm -f ly-app >/dev/null 2>&1 || true; docker run -d --name ly-app --network $net "${env[@]}" library:test >/dev/null; }
status() { docker exec ly-app curl -s -o /dev/null -w '%{http_code}' http://127.0.0.1/health 2>/dev/null || true; }

echo "First schema, as an old site has it"
db < database/schema.sql
db -e "INSERT INTO admin_roles (name, display_name, permissions_json) VALUES ('content_admin', 'Content', '[\"resources.manage\",\"requests.manage\"]')"
start
for _ in $(seq 30); do [[ "$(status)" == 200 ]] && break; sleep 1; done
[[ "$(status)" == 200 ]] || { at=unhealthy; echo "[FAIL] not healthy after the upgrade"; exit 1; }
echo "[PASS] healthy after the upgrade"
perms=$(db -N -e "SELECT permissions_json FROM admin_roles WHERE name = 'content_admin'")
[[ "$perms" == *resources.publish* && "$perms" != *resources.manage* && "$perms" != *resources.purge* ]] || { at="roles: $perms"; exit 1; }
echo "[PASS] old roles were converted"
[[ "$(db -N -e 'SELECT COUNT(*) FROM deployments')" == 1 ]] || { at=deployments; exit 1; }
echo "[PASS] the version was recorded"

echo "Broken migration"
db -e "DELETE FROM migrations WHERE migration LIKE '004%'; DROP TABLE form_submissions; CREATE VIEW form_submissions AS SELECT 1 AS x"
start
code=$(timeout 60 docker wait ly-app)
[[ "$code" != 0 ]] || { echo "[FAIL] the site started after a failed migration"; exit 1; }
echo "[PASS] a failed migration stops the site from starting"
