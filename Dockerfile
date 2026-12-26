# syntax=docker/dockerfile:1

# TribuBudget, all in one: the Angular app and the Symfony API (nginx and PHP-FPM), its PostgreSQL
# database and the scheduler of what falls due. Secrets and database are created at the first start in /data:
#   docker run -d --name tribubudget -p 8080:80 -v tribubudget:/data iemperor/tribubudget
# then the installation code is in: docker logs tribubudget

ARG PHP_VERSION=8.4
ARG NODE_VERSION=24
# Pinned: Alpine 3.25 no longer packages PostgreSQL 16, whose data every installation holds in
# /data/postgres. A newer Alpine first needs a migration of these data to a newer PostgreSQL.
ARG ALPINE_VERSION=3.24

# ---- Angular application ----
FROM node:${NODE_VERSION}-bookworm-slim AS frontend
WORKDIR /build
COPY frontend/package.json frontend/package-lock.json ./
RUN npm ci --no-audit --no-fund
COPY frontend/ ./
RUN npx ng build --configuration production --output-path dist

# ---- PHP application ----
# nginx and PHP-FPM from Alpine and the official PHP image: no Go binary, whose embedded libraries
# the scanners report without an Alpine fix (FrankenPHP until 0.3.1)
FROM php:${PHP_VERSION}-fpm-alpine${ALPINE_VERSION} AS app

# Version answered by /api/health: docker build --build-arg APP_VERSION=0.1.0 …
ARG APP_VERSION=dev
ENV APP_VERSION=${APP_VERSION} \
    APP_ENV=prod \
    APP_DEBUG=0 \
    # The reverse proxy that provides HTTPS (same host or Docker network): trusted for the
    # visitor's IP and the HTTPS scheme (Secure cookies). Override with its address if needed.
    TRUSTED_PROXIES=private_ranges \
    COMPOSER_ALLOW_SUPERUSER=1

# Refuses a base image with a vulnerable PHP (CVE-2026-109618 and CVE-2026-109619, "PHP2Shell":
# remote code execution without authentication, fixed in 8.4.27). Rebuild with --pull.
ARG PHP_MIN_VERSION=8.4.27
RUN php -r 'exit(version_compare(PHP_VERSION, getenv("PHP_MIN_VERSION"), ">=") ? 0 : 1);' \
    || { echo "PHP $(php -r 'echo PHP_VERSION;') trop ancien : $PHP_MIN_VERSION minimum (failles de sécurité). Reconstruisez avec --pull." >&2; exit 1; }

# apk upgrade: the Alpine security fixes published since the base image was built (curl…)
COPY --from=mlocati/php-extension-installer:2 /usr/bin/install-php-extensions /usr/local/bin/
RUN install-php-extensions pdo_pgsql intl zip opcache \
    && rm /usr/local/bin/install-php-extensions \
    && apk upgrade --no-cache \
    && apk add --no-cache nginx curl tini su-exec openssl postgresql16 postgresql16-client \
    && mkdir -p /run/postgresql && chown postgres:postgres /run/postgresql \
    && cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"

# SQLite: the official PHP image links PHP to libsqlite3 (TribuBudget only uses PostgreSQL). Alpine 3.24
# still ships sqlite-libs 3.53.4 (CVE-2026-119373, CVE-2026-119374, CVE-2026-119379: heap overflows,
# fixed in 3.54.0): until it publishes the fix, this one library comes from Alpine edge. The step
# expires by itself: once Alpine 3.24 has >= 3.54.0, a rebuild with --pull keeps the official package.
ARG SQLITE_MIN_VERSION=3.54.0
RUN installed="$(apk info -e -v sqlite-libs | sed 's/^sqlite-libs-//; s/-r[0-9]*$//')" \
    && if [ "$(apk version -t "$installed" "$SQLITE_MIN_VERSION")" = '<' ]; then \
        apk add --no-cache --repository=https://dl-cdn.alpinelinux.org/alpine/edge/main "sqlite-libs>=$SQLITE_MIN_VERSION"; \
    fi \
    && apk info -e -v sqlite-libs \
    && php -r 'new PDO("sqlite::memory:");' \
    && php -m | grep -qx pdo_pgsql
COPY docker/php.ini $PHP_INI_DIR/conf.d/zz-tribubudget.ini
COPY docker/php-fpm.conf /usr/local/etc/php-fpm.d/zz-tribubudget.conf
COPY docker/nginx.conf /etc/nginx/nginx.conf
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer

WORKDIR /app

# Dependencies first: rebuilt only when composer.json/lock change
COPY backend/composer.json backend/composer.lock backend/symfony.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-progress --no-interaction

COPY backend/ ./
COPY --from=frontend /build/dist/browser/ ./public/
RUN composer dump-autoload --no-dev --classmap-authoritative \
    && php bin/console cache:clear --no-warmup \
    && php bin/console cache:warmup \
    # Everything that must survive an update lives in the /data volume (database with the
    # sessions, secrets, installation code)
    && mkdir -p /data var \
    && rm -rf var/setup \
    && ln -s /data/setup var/setup \
    && chown -R www-data:www-data /data var

COPY --chmod=755 docker/web.sh /usr/local/bin/tribubudget-web
COPY --chmod=755 docker/entrypoint.sh /usr/local/bin/tribubudget-entrypoint
COPY --chmod=755 docker/scheduler.sh /usr/local/bin/tribubudget-scheduler
COPY --chmod=755 docker/console.sh /usr/local/bin/console

# The entrypoint starts as root to prepare /data and the database, then runs every service under
# its own user (postgres, www-data; the web server's workers); tini forwards the stop signal and
# reaps the processes
VOLUME /data
EXPOSE 80

# First start: the database is created, which takes a little longer
HEALTHCHECK --interval=15s --timeout=5s --start-period=180s --retries=5 \
    CMD curl -fsS http://localhost/api/health > /dev/null || exit 1

# The PHP image stops with SIGQUIT (for PHP-FPM alone): the entrypoint waits for SIGTERM to stop
# the web server, the scheduler and the database cleanly
STOPSIGNAL SIGTERM
ENTRYPOINT ["/sbin/tini", "--", "tribubudget-entrypoint"]
CMD ["tribubudget-web"]
