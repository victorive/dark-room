# syntax=docker/dockerfile:1.7

ARG PHP_IMAGE=dunglas/frankenphp:1-php8.5-alpine
ARG NODE_IMAGE=node:24-alpine
ARG COMPOSER_IMAGE=composer:2

FROM ${NODE_IMAGE} AS node
FROM ${COMPOSER_IMAGE} AS composer

FROM ${PHP_IMAGE} AS base

RUN install-php-extensions pdo_pgsql intl opcache bcmath pcntl redis \
    && cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
    && adduser -D -u 10001 app \
    && setcap -r /usr/local/bin/frankenphp \
    && chown -R app:app /config/caddy /data/caddy

COPY docker/php/app.ini "$PHP_INI_DIR/conf.d/zz-app.ini"

WORKDIR /app

# The Wayfinder Vite plugin calls artisan, so assets are built on a PHP image that also has Node.
FROM base AS tools

RUN apk add --no-cache libstdc++ && chown -R app:app /app
COPY --from=composer /usr/bin/composer /usr/bin/composer
COPY --from=node /usr/local/bin/node /usr/local/bin/node
COPY --from=node /usr/local/lib/node_modules /usr/local/lib/node_modules
RUN ln -s ../lib/node_modules/npm/bin/npm-cli.js /usr/local/bin/npm \
    && ln -s ../lib/node_modules/npm/bin/npx-cli.js /usr/local/bin/npx

USER app
ENV COMPOSER_NO_INTERACTION=1

FROM tools AS build

COPY --chown=app:app composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist

COPY --chown=app:app package.json package-lock.json .npmrc ./
RUN npm ci --no-audit --no-fund

COPY --chown=app:app app app
COPY --chown=app:app bootstrap bootstrap
COPY --chown=app:app config config
COPY --chown=app:app database database
COPY --chown=app:app public public
COPY --chown=app:app resources resources
COPY --chown=app:app routes routes
COPY --chown=app:app storage storage
COPY --chown=app:app artisan vite.config.ts tsconfig.json ./
RUN composer dump-autoload --no-dev --classmap-authoritative \
    && npm run build \
    && rm -rf node_modules

FROM tools AS dev

USER root
COPY docker/php/dev.ini "$PHP_INI_DIR/conf.d/zz-dev.ini"
USER app

COPY --chown=app:app composer.json composer.lock ./
RUN composer install --no-scripts --no-autoloader --prefer-dist

COPY --chown=app:app package.json package-lock.json .npmrc ./
RUN npm ci --no-audit --no-fund

COPY --chown=app:app . .
RUN cp .env.example .env \
    && composer dump-autoload \
    && php artisan key:generate --force \
    && npm run build

CMD ["php", "artisan", "test"]

FROM base AS runtime

ENV APP_ENV=production \
    LOG_CHANNEL=stderr \
    FRANKENPHP_CONFIG="num_threads 4" \
    CADDY_SERVER_EXTRA_DIRECTIVES='header /build/* Cache-Control "public, max-age=31536000, immutable"'

COPY --chmod=0755 docker/entrypoint.sh /usr/local/bin/app-entrypoint
COPY --from=build --chown=app:app /app /app

USER app
EXPOSE 8080

HEALTHCHECK --interval=30s --timeout=3s --start-period=20s --retries=3 \
    CMD wget -qO- "http://127.0.0.1:${PORT:-8080}/up" >/dev/null || exit 1

ENTRYPOINT ["app-entrypoint"]
CMD ["frankenphp", "run", "--config", "/etc/frankenphp/Caddyfile"]
