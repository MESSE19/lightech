FROM php:8.3-apache-bookworm

RUN apt-get update \
 && apt-get install -y --no-install-recommends ghostscript libzip-dev libpng-dev libjpeg62-turbo-dev libfreetype6-dev \
 && docker-php-ext-configure gd --with-freetype --with-jpeg \
 && docker-php-ext-install -j"$(nproc)" pdo_mysql gd opcache zip \
 && rm -rf /var/lib/apt/lists/*

ENV APACHE_DOCUMENT_ROOT=/var/www/html/public
RUN a2enmod rewrite headers expires \
 && sed -ri 's!/var/www/html!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/sites-available/*.conf \
 && printf '<Directory ${APACHE_DOCUMENT_ROOT}>\n    AllowOverride All\n    Require all granted\n</Directory>\nServerTokens Prod\nServerSignature Off\n' > /etc/apache2/conf-available/library.conf \
 && a2enconf library

COPY docker/php.ini /usr/local/etc/php/conf.d/library.ini
COPY docker/entrypoint.sh /usr/local/bin/library-entrypoint
RUN chmod +x /usr/local/bin/library-entrypoint

WORKDIR /var/www/html
COPY --chown=www-data:www-data . /var/www/html

ARG APP_VERSION=development
ENV APP_VERSION=${APP_VERSION}
HEALTHCHECK --interval=30s --timeout=5s --start-period=45s --retries=3 CMD curl -fsS http://127.0.0.1/health || exit 1

ENTRYPOINT ["library-entrypoint"]
CMD ["apache2-foreground"]
