#!/usr/bin/env bash
# Starts Traefik with the real route files and checks every subdomain in docs/DOMAINS.md. Needs Docker and jq.
set -euo pipefail
cd "$(dirname "$0")/../.."
work=$(mktemp -d); trap 'docker compose -p lyroutes -f "$work/c.json" down -v >/dev/null 2>&1; rm -rf "$work"' EXIT
jq '.services["portal-routes"].labels |= with_entries(select(.key | test("certresolver") | not))
  | .services.library = {image:"traefik/whoami:v1.11", labels:{"traefik.enable":"true","traefik.http.routers.library.rule":"Host(`library.lightyears.tech`)","traefik.http.routers.library.entrypoints":"websecure","traefik.http.routers.library.tls":"true"}}
  | .services.traefik = {image:"traefik:v3.6", command:["--providers.docker=true","--providers.docker.exposedbydefault=false","--entrypoints.websecure.address=:443"], ports:["127.0.0.1:8443:443"], volumes:["/var/run/docker.sock:/var/run/docker.sock:ro"]}' \
  deploy/portals.compose.yaml > "$work/c.json"
grep -q 'Host(`library.lightyears.tech`)' docker-compose.yml && grep -q 'Host(`studio.lightyears.tech`)' course-studio/docker-compose.yml
docker compose -p lyroutes -f "$work/c.json" up -d
sleep 6
bad=0
check() { got=$(curl -sk --resolve "$1:8443:127.0.0.1" -o /dev/null -w '%{http_code} %{redirect_url}' "https://$1:8443/"); if [[ "$got" == "$2" ]]; then echo "[PASS] $1"; else echo "[FAIL] $1 gave '$got', expected '$2'"; bad=1; fi; }
site=https://lightyears.tech/local/lightyears
check teacher.lightyears.tech "302 $site/hub.php"
check family.lightyears.tech "302 $site/family.php"
check student.lightyears.tech "302 $site/student.php"
check learn.lightyears.tech "302 $site/student.php"
check director.lightyears.tech "302 $site/director.php"
check academy.lightyears.tech "302 $site/academy.php"
check library.lightyears.tech "200 "
check unknown.lightyears.tech "404 "
exit $bad
