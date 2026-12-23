#!/bin/sh
set -e
cd /var/www/html/storage
mkdir -p resources thumbnails cache logs tmp/uploads
php /var/www/html/database/upgrade.php
find . ! -user www-data -exec chown www-data:www-data {} +
exec docker-php-entrypoint "$@"
