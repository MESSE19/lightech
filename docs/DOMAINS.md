# Domains

The one domain is **lightyears.tech**. `light-years.tech` is not used: it does not answer, and nothing in the code refers to it.
New addresses are always `name.lightyears.tech`.

| Address | Serves | Routed by |
|---|---|---|
| lightyears.tech | Moodle: sign-in, learning, assessment, competency | Moodle project on the server |
| teacher, family, student, learn, director, academy | Redirect to that role's page in Moodle | `deploy/portals.compose.yaml` |
| library.lightyears.tech | Library | `docker-compose.yml` |
| studio.lightyears.tech | Course Studio, for staff who write courses | `course-studio/docker-compose.yml` |

`www.lightyears.tech` has no working address. Add a DNS record and a redirect if people type it.

`tests/ci/routing.sh` checks these routes against a real Traefik on every change. `deploy/monitor.sh` checks the live addresses.
