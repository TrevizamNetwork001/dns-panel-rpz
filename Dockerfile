FROM composer:2.11.4@sha256:e9b7acaf51666397cca0df2e570b7e1bf01a3bb8154737244025b6e215baaa0e AS vendor
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --no-progress --prefer-dist --optimize-autoloader --no-scripts
COPY . .
RUN composer dump-autoload --no-dev --no-interaction --optimize --classmap-authoritative

# Full build for a new installation: assets and PHP code use the same revision.
FROM node:22-alpine AS assets
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci --ignore-scripts
COPY --from=vendor /app /app
RUN npm run build

FROM php:8.4.29-fpm-alpine@sha256:d17ceb771c11fd5d5afa8c5a520224a0dc21fa9ed86800e5d7d0b5dd53305a8f AS app
RUN apk add --no-cache ca-certificates curl fcgi icu-libs libzip libxml2 py3-pip py3-virtualenv python3 sqlite xz \
    && apk add --no-cache --virtual .build-deps curl-dev icu-dev libzip-dev libxml2-dev linux-headers oniguruma-dev sqlite-dev $PHPIZE_DEPS \
    && docker-php-ext-install -j"$(nproc)" bcmath curl intl mbstring opcache pcntl pdo_sqlite sockets zip \
    && php -m | grep -Eiq '^dom$' \
    && php -m | grep -Eiq '^simplexml$' \
    && php -m | grep -Eiq '^xml$' \
    && apk del .build-deps
COPY docker/requirements-anatel.txt /tmp/requirements-anatel.txt
RUN python3 -m venv /opt/anatel-venv \
    && /opt/anatel-venv/bin/pip install --no-cache-dir --disable-pip-version-check -r /tmp/requirements-anatel.txt \
    && rm /tmp/requirements-anatel.txt
RUN apk add --no-cache bind-tools su-exec openssh-client
WORKDIR /var/www/html
COPY --from=vendor --chown=www-data:www-data /app /var/www/html
COPY --from=assets --chown=www-data:www-data /app/public/build /var/www/html/public/build
COPY --chmod=0644 docker/php.ini /usr/local/etc/php/conf.d/zz-rpz.ini
COPY --chmod=0644 docker/php-fpm.conf /usr/local/etc/php-fpm.d/zz-rpz.conf
COPY --chmod=0644 docker/php-fpm.contabo.conf /usr/local/etc/php-fpm.d/zzzz-contabo.conf
COPY docker/init.sh /usr/local/bin/rpz-init
COPY docker/install/init.sh /usr/local/bin/rpz-install-init
COPY docker/backup.sh /usr/local/bin/rpz-backup
COPY docker/automation-loop.sh /usr/local/bin/rpz-automation
RUN chmod 0755 /usr/local/bin/rpz-* \
    && ln -sfn ../storage/app/public public/storage
USER www-data
HEALTHCHECK --interval=30s --timeout=5s --start-period=20s --retries=3 CMD SCRIPT_NAME=/fpm-ping SCRIPT_FILENAME=/fpm-ping REQUEST_METHOD=GET cgi-fcgi -bind -connect 127.0.0.1:9000 | grep -q pong || exit 1
CMD ["php-fpm", "-F"]

FROM nginx:1.30.9-alpine@sha256:83cc137be6094da4a311e2882a048eb15d463ff06250f4c05dd611d27468bdce AS web
COPY --chmod=0644 docker/nginx-runtime.conf /etc/nginx/nginx.conf
COPY --chmod=0644 docker/nginx.conf /etc/nginx/conf.d/default.conf
COPY --from=vendor --chown=nginx:nginx /app/public /var/www/html/public
COPY --from=assets --chown=nginx:nginx /app/public/build /var/www/html/public/build
RUN ln -sfn ../storage/app/public /var/www/html/public/storage
USER nginx
HEALTHCHECK --interval=30s --timeout=5s --start-period=20s --retries=3 CMD wget -q -O /dev/null http://127.0.0.1:8080/up || exit 1
