# syntax=docker/dockerfile:1

# Label Office as one image: Apache with PHP, and the programs the
# application calls (ffmpeg, pdftotext, mariadb-dump). The same image runs
# the web server, the queue worker and the scheduler; compose.yaml starts
# the three of them and a database.
#
# The image is built from an unpacked release archive, which already holds
# the PHP packages and the built interface, with its folder as the context:
#
#     docker build --build-arg VERSION=v1.2.3 -t label-office .
FROM php:8.4-apache

# ponytail: the headers the extensions are compiled against stay in the image; a build stage of its own takes them out when the size starts to matter.
RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        ffmpeg poppler-utils mariadb-client \
        libicu-dev libzip-dev libpng-dev libjpeg62-turbo-dev libwebp-dev \
    && docker-php-ext-configure gd --with-jpeg --with-webp \
    && docker-php-ext-install -j"$(nproc)" bcmath exif gd intl opcache pcntl pdo_mysql sockets zip \
    && pecl install redis \
    && docker-php-ext-enable redis \
    && rm -rf /var/lib/apt/lists/* /tmp/pear

RUN mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"

COPY <<'INI' /usr/local/etc/php/conf.d/label-office.ini
expose_php = Off
memory_limit = 512M

; An audio master is uploaded in one piece, and over a slow line that takes a while.
upload_max_filesize = 1024M
post_max_size = 1024M
max_input_time = 3600
INI

# mariadb-dump of this version insists on an encrypted connection it can verify, which a database server in the same compose network does not offer.
COPY <<'CNF' /etc/mysql/conf.d/label-office.cnf
[client-mariadb]
disable-ssl-verify-server-cert
CNF

# Port 8080, so that the web server needs no root rights.
COPY <<'CONF' /etc/apache2/sites-available/000-default.conf
ServerName localhost
ServerTokens Prod
ServerSignature Off

<VirtualHost *:8080>
    DocumentRoot /var/www/html/public

    # PHP decides how large an upload may be. Apache's own limit of 1 GB would refuse the largest master before PHP sees it.
    LimitRequestBody 0

    <Directory /var/www/html/public>
        Options -Indexes
        AllowOverride None
        Require all granted
        FallbackResource /index.php
    </Directory>
</VirtualHost>
CONF

RUN sed -i 's/^Listen 80$/Listen 8080/' /etc/apache2/ports.conf

COPY --chmod=755 <<'SH' /usr/local/bin/label-office
#!/bin/sh
set -e

# A folder mounted from the host starts empty.
mkdir -p storage/app/private storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs

# The key that encrypts stored passwords: the one given as APP_KEY, else one
# that is made on the first start and kept with the files.
if [ -z "$APP_KEY" ]; then
    [ -s storage/app/key ] || (umask 077 && php artisan key:generate --show > storage/app/key)
    APP_KEY=$(cat storage/app/key)
    export APP_KEY
fi

# Only the web server brings the database up to date, so that the worker and
# the scheduler do not try the same at the same moment.
if [ "$1" = apache2-foreground ]; then
    php artisan migrate --force
fi

# Reads the settings once, so that "docker compose exec app php artisan ..."
# knows the key as well.
php artisan optimize

exec "$@"
SH

ARG VERSION
ENV APP_VERSION=$VERSION \
    APP_URL=http://localhost:8080 \
    LOG_STACK=daily,stderr

LABEL org.opencontainers.image.title="Label Office" \
      org.opencontainers.image.description="The open-source back office for independent labels" \
      org.opencontainers.image.source="https://github.com/wrklst/label-office" \
      org.opencontainers.image.licenses="MIT" \
      org.opencontainers.image.version=$VERSION

COPY --chown=www-data:www-data . /var/www/html

USER www-data
EXPOSE 8080

ENTRYPOINT ["label-office"]
CMD ["apache2-foreground"]
