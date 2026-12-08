#!/bin/sh
# Make sure the persistent storage volume has its folders and belongs to the web server user.
set -e
cd /var/www/html/storage
mkdir -p resources thumbnails cache logs
find . ! -user www-data -exec chown www-data:www-data {} + 2>/dev/null || true
exec docker-php-entrypoint "$@"
