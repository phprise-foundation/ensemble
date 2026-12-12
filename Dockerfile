FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-interaction --prefer-dist --optimize-autoloader

FROM node:24 AS frontend
ARG ENSEMBLE_VERSION=dev
ENV VITE_ENSEMBLE_VERSION=$ENSEMBLE_VERSION
WORKDIR /frontend
COPY frontend/package.json frontend/package-lock.json ./
RUN npm ci
COPY frontend/ ./
RUN npm run build

FROM golang:1.27 AS warden
ARG OPEN_WARDEN_VERSION=v0.8.3
RUN CGO_ENABLED=0 go install -trimpath \
    -ldflags="-s -w -X main.version=${OPEN_WARDEN_VERSION}" \
    github.com/esdras-schonevald/open-warden/cmd/open-warden@${OPEN_WARDEN_VERSION}

FROM debian:bookworm-slim AS engine
ARG OPENCODE_VERSION=2.0.29
RUN apt-get update \
    && apt-get install -y --no-install-recommends curl ca-certificates unzip \
    && rm -rf /var/lib/apt/lists/* \
    && curl -fsSL https://opencode.ai/v2/install | bash -s -- \
        --version "${OPENCODE_VERSION}" --no-modify-path

FROM php:8.4-apache
ARG ENSEMBLE_VERSION=dev
ENV ENSEMBLE_VERSION=${ENSEMBLE_VERSION}
RUN apt-get update \
    && apt-get install -y --no-install-recommends git libpq-dev libcurl4-openssl-dev \
    && rm -rf /var/lib/apt/lists/* \
    && docker-php-ext-install -j"$(nproc)" pdo_pgsql pgsql curl \
    && a2enmod rewrite \
    && rm -f /var/log/apache2/*.log \
    && touch /var/log/apache2/error.log /var/log/apache2/access.log /var/log/apache2/other_vhosts_access.log \
    && chown -R www-data:www-data /var/log/apache2 \
    && printf 'ServerName localhost\nErrorLog /var/log/apache2/error.log\n' > /etc/apache2/conf-enabled/zz-ensemble.conf

COPY apache.conf /etc/apache2/sites-available/000-default.conf
WORKDIR /var/www/html
COPY --from=vendor /app/vendor/ vendor/
COPY src/ src/
COPY config/ config/
COPY public/ public/
COPY --from=frontend /public/app/ public/app/
COPY bin/ bin/
RUN chmod -R a+x bin/ \
    && ENSEMBLE_VERSION="${ENSEMBLE_VERSION}" php bin/openapi \
    && mkdir -p var /var/lib/ensemble/workdirs \
    && chown -R www-data:www-data var /var/lib/ensemble
COPY --from=warden /go/bin/open-warden /usr/local/bin/open-warden
COPY --from=engine /root/.opencode/bin/opencode /usr/local/bin/opencode

ENV APP_ENV=production
ENV ENSEMBLE_WORKDIR_ROOT=/var/lib/ensemble/workdirs
ENV ENSEMBLE_RUNNER_HEARTBEAT=/var/www/html/var/runner-heartbeat
RUN mkdir -p /var/cache/ensemble/composer /var/cache/ensemble/npm /var/cache/ensemble/pip /var/cache/ensemble/go /var/cache/ensemble/cargo /var/cache/ensemble/gradle \
    && printf '{"config":{"preferred-install":"dist"}}' > /var/cache/ensemble/composer/config.json \
    && chown -R www-data:www-data /var/cache/ensemble
ENV COMPOSER_HOME=/var/cache/ensemble/composer \
    COMPOSER_CACHE_DIR=/var/cache/ensemble/composer/cache \
    npm_config_cache=/var/cache/ensemble/npm \
    PIP_CACHE_DIR=/var/cache/ensemble/pip \
    GOMODCACHE=/var/cache/ensemble/go \
    CARGO_HOME=/var/cache/ensemble/cargo \
    GRADLE_USER_HOME=/var/cache/ensemble/gradle
VOLUME ["/var/www/html/var", "/var/lib/ensemble/workdirs"]
EXPOSE 80

COPY bin/entrypoint /usr/local/bin/entrypoint
ENTRYPOINT ["/usr/local/bin/entrypoint"]
