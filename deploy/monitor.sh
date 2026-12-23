#!/usr/bin/env bash
# Checks every public address and the error logs. Prints only problems, so cron emails (or logs) only when something is wrong.
# Cron: */10 * * * * root /root/lightyears/deploy/monitor.sh >> /var/log/lightyears-monitor.log 2>&1
set -uo pipefail
expect() { got=$(curl -s -m 15 -o /dev/null -w '%{http_code}' "https://$1"); [[ "$got" == "$2" ]] || { echo "$(date -u +%FT%TZ) https://$1 gave $got, expected $2"; bad=1; }; }
bad=0
expect lightyears.tech/login/index.php 200
expect library.lightyears.tech/health 200
expect studio.lightyears.tech/api/session 200
for name in teacher family student learn director academy; do expect "$name.lightyears.tech/" 302; done
app=$(docker ps -q --filter label=com.docker.compose.project=library --filter label=com.docker.compose.service=library)
if [[ -n "$app" ]]; then
  count=$(docker exec "$app" sh -c 'find storage/logs -name php_errors.log -mmin -10 -exec tail -n 200 {} +' | grep -c "$(date -u +%d-%b-%Y)" || true)
  [[ "${count:-0}" -lt 20 ]] || { echo "$(date -u +%FT%TZ) library logged $count recent errors"; bad=1; }
fi
exit $bad
