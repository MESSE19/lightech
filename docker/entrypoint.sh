#!/bin/sh
set -e
cd /var/www/html/storage
mkdir -p resources thumbnails cache logs tmp/uploads
php /var/www/html/database/upgrade.php || true
find . ! -user www-data -exec chown www-data:www-data {} + 2>/dev/null || true
exec docker-php-entrypoint "$@"
