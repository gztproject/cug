# syntax=docker/dockerfile:1
# SPDX-License-Identifier: AGPL-3.0-or-later

FROM dunglas/frankenphp:1.14.3-php8.5-trixie AS base

# exif: photo orientation; gd: thumbnails; intl: dates and country names.
# On its own, so that changes below don't compile the extensions again.
RUN install-php-extensions exif gd intl opcache pdo_pgsql zip @composer

# heif-dec reads the HEIC photos of iPhones, which gd can't. See src/Storage/HeifDecoder.php.
RUN apt-get update \
    && apt-get install --yes --no-install-recommends libheif-examples \
    && rm -rf /var/lib/apt/lists/*

RUN set -e; \
    # The binary carries cap_net_bind_service. We listen on 8080, and with all
    # capabilities dropped (see compose.yaml) the kernel would refuse to run it.
    setcap -r /usr/local/bin/frankenphp \
    && groupadd --gid 1000 app \
    && useradd --uid 1000 --gid app --create-home app \
    && mkdir -p /app /var/lib/cug/files /var/lib/cug/thumbnails /var/lib/cug/sessions /var/lib/cug/tmp /home/app/.composer \
    && chown -R app:app /app /var/lib/cug /home/app/.composer /data /config

COPY docker/php.ini "$PHP_INI_DIR/conf.d/zz-cug.ini"
COPY docker/Caddyfile /etc/frankenphp/Caddyfile
COPY docker/entrypoint.sh /usr/local/bin/cug-entrypoint

ENV COMPOSER_HOME=/home/app/.composer MAX_UPLOAD_MB=500 POST_MAX_MB=516
WORKDIR /app
EXPOSE 8080
ENTRYPOINT ["cug-entrypoint"]
CMD ["frankenphp", "run", "--config", "/etc/frankenphp/Caddyfile"]
HEALTHCHECK --interval=30s --timeout=5s --start-period=20s --retries=3 \
    CMD curl --fail --silent --output /dev/null http://127.0.0.1:8080/healthz || exit 1

# Development and CI: the source is bind-mounted over /app.
FROM base AS dev
# Node only checks the JavaScript, see tests/js/check.mjs. Nothing in the site needs it, so the image that runs has none.
RUN apt-get update \
    && apt-get install --yes --no-install-recommends nodejs \
    && rm -rf /var/lib/apt/lists/*
RUN mv "$PHP_INI_DIR/php.ini-development" "$PHP_INI_DIR/php.ini"
ENV APP_ENV=dev APP_DEBUG=1
USER app

FROM base AS prod
RUN mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"
COPY docker/php-prod.ini "$PHP_INI_DIR/conf.d/zzz-cug-prod.ini"
ENV APP_ENV=prod APP_DEBUG=0
USER app
COPY --chown=app:app composer.json composer.lock symfony.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --no-interaction --prefer-dist
COPY --chown=app:app . .
# Preparing the cache asks for these two, but only their real values at run time are used.
RUN export APP_SECRET=build DATABASE_URL='postgresql://build@build/build?serverVersion=18'; \
    composer dump-autoload --no-dev --classmap-authoritative \
    && php bin/console assets:install public \
    && php bin/console asset-map:compile \
    && php bin/console cache:clear
ARG APP_VERSION=dev
ENV APP_VERSION=$APP_VERSION
