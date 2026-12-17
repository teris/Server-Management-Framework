# SMF PHP-WebUI only (php-fpm + nginx sidecar). No Python app image, no Rust desktop.
# Build context: repository root (Version 4.0.0 tree / GitHub checkout).
# PHP in image: 8.4 (app stays compatible with 8.3 / 8.4 / 8.5; 8.6 prepared).

ARG PHP_VERSION=8.4

# -----------------------------------------------------------------------------
# php-fpm runtime with WebUI + PHP-SDK from the monorepo
# -----------------------------------------------------------------------------
FROM php:${PHP_VERSION}-fpm-bookworm AS php

RUN set -eux; \
    apt-get update; \
    apt-get install -y --no-install-recommends \
        libcurl4-openssl-dev \
        libonig-dev \
        libpq-dev \
        libsqlite3-dev \
        libxml2-dev \
        $PHPIZE_DEPS; \
    docker-php-ext-install -j"$(nproc)" \
        soap \
        mbstring \
        pdo_sqlite \
        pdo_mysql \
        pdo_pgsql; \
    # curl + xml are typically already present in the official image; keep them enabled.
    php -m | grep -qi '^curl$' || docker-php-ext-install curl; \
    php -m | grep -qi '^xml$' || docker-php-ext-install xml; \
    apt-get purge -y --auto-remove -o APT::AutoRemove::RecommendsImportant=false $PHPIZE_DEPS; \
    rm -rf /var/lib/apt/lists/*

COPY deploy/php-webui/docker/php-fpm-pool.conf /usr/local/etc/php-fpm.d/zz-smf.conf
COPY deploy/php-webui/docker/entrypoint.sh /usr/local/bin/smf-entrypoint
RUN chmod 0755 /usr/local/bin/smf-entrypoint

# Application tree (no secrets, no providers.json / webui-users.json).
COPY --chown=www-data:www-data sdk/php /opt/smf/sdk/php
COPY --chown=www-data:www-data sdk/spec /opt/smf/sdk/spec
COPY --chown=www-data:www-data webui /opt/smf/webui
COPY --chown=www-data:www-data database /opt/smf/database
COPY --chown=www-data:www-data docs /opt/smf/docs
COPY --chown=www-data:www-data config/providers.example.json /opt/smf/config/providers.example.json
COPY --chown=www-data:www-data config/webui.env.example /opt/smf/config/webui.env.example

ENV SMF_INSTALL_ROOT=/opt/smf \
    SMF_WEBUI_CONFIG_DIR=/var/lib/smf/config \
    SMF_WEBUI_STATE_DIR=/var/lib/smf/state \
    SMF_PROVIDERS_CONFIG=/var/lib/smf/config/providers.json \
    SMF_WEBUI_USERS_FILE=/var/lib/smf/config/webui-users.json \
    SMF_WEBUI_DB_DSN=sqlite:/var/lib/smf/state/webui.sqlite3

WORKDIR /opt/smf
RUN install -d -m 0750 -o www-data -g www-data /var/lib/smf /var/lib/smf/config /var/lib/smf/state

# Entrypoint may briefly run as root to fix volume ownership, then starts php-fpm
# (master root + workers www-data). No default admin password is baked in.
EXPOSE 9000
ENTRYPOINT ["/usr/local/bin/smf-entrypoint"]
CMD ["php-fpm", "-F"]
HEALTHCHECK --interval=30s --timeout=5s --start-period=20s --retries=3 \
    CMD php-fpm -t || exit 1

# -----------------------------------------------------------------------------
# nginx sidecar: docroot is only webui/public; PHP scripts execute on the php service
# -----------------------------------------------------------------------------
FROM nginx:1.27-alpine AS web

COPY --chown=nginx:nginx webui/public /var/www/html
COPY --chown=nginx:nginx docs /var/www/docs
COPY deploy/php-webui/docker/nginx.conf /etc/nginx/conf.d/default.conf

# Non-root: listen on 8080 (see nginx.conf). Compose may set user: 101:101.
RUN chown -R nginx:nginx /var/cache/nginx /var/log/nginx /etc/nginx/conf.d /var/www/html /var/www/docs \
    && touch /tmp/nginx.pid \
    && chown nginx:nginx /tmp/nginx.pid \
    && sed -i 's|pid .*|pid /tmp/nginx.pid;|' /etc/nginx/nginx.conf

USER nginx
EXPOSE 8080
HEALTHCHECK --interval=30s --timeout=5s --start-period=10s --retries=3 \
    CMD wget -qO- http://127.0.0.1:8080/index.php >/dev/null || exit 1
