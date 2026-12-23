# Releasing and going back

## What happens before a release
Every pull request runs `.github/workflows/docker-image.yml`: syntax, library and governance suites, Studio tests, the plugin in a real Moodle 5.0
(screens, PHPUnit, upgrade from the live version), subdomain routes, and the image on MariaDB, including a migration that is made to fail.
An image is published only from `main`, only when all of these pass. Its only tag is the commit id, so it never changes.

## Library
First time only: on the server, keep a copy of `/docker/library/compose.yaml`, compare it with the repository's `docker-compose.yml`, and replace it.

```
bash deploy/library-release.sh FULL_COMMIT_ID
```
It backs up the database and files, test-restores the backup, starts the version and waits for `/health`. If the version is unhealthy it goes back to the old one.
Migrations run when the container starts. If one fails, the container stops with an error and does not serve pages.

Before the first release with the new review rule, list what will be hidden:
`docker compose exec library php database/visibility_report.php`

**Go back:** run the script with the earlier commit id (see `/root/lightyears-releases.log`). To restore data, stop the library, load `library.sql.gz`
into its database, unpack `files.tgz` into the storage volume, then start the earlier version.

## Moodle plugin
```
tar -C moodle/public/local -czf lightyears.tgz lightyears
bash deploy/plugin-release.sh lightyears.tgz COMMIT_ID     # on the server
```
It backs up, test-restores, upgrades in maintenance mode and restores the old plugin and database if anything fails.
**Go back later:** unpack `lightyears.tgz` from the backup folder and load its `moodle.sql.gz`. Work saved after the backup is lost, so prefer a fix when learners have already used the new version.

## Course Studio
Its image is built on the server. Copy `course-studio/` to `/docker/course-studio` (keep its `.env`), back up `/data` in the container, then run
`docker compose up -d --build` there. Studio and the plugin work together in either order.

## Versions, backups and monitoring
- `/root/lightyears-releases.log` lists every release. The library also keeps its own `deployments` table and shows the version at `/health`.
- `bash deploy/verify-backup.sh FILE.sql.gz TABLE...` proves that a backup can be restored.
- Install `deploy/monitor.sh` in cron. It writes a line only when an address or the error log has a problem.
- `docker compose exec library php database/cleanup_orphans.php` lists stored files that no document uses.
