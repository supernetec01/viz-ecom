FROM node:22-bookworm-slim AS assets
WORKDIR /build
COPY package.json package-lock.json ./
RUN npm ci --no-audit --no-fund
COPY resources ./resources
COPY vite.config.js ./
RUN npm run build

FROM composer:2 AS composer-bin
FROM docker:29-cli AS docker-bin
FROM php:8.4-cli-bookworm
RUN apt-get update && apt-get install --no-install-recommends -y \
    libpq-dev libicu-dev libzip-dev libonig-dev libpng-dev libjpeg62-turbo-dev libfreetype6-dev unzip ca-certificates \
    && docker-php-ext-configure gd --with-jpeg --with-freetype \
    && docker-php-ext-install -j2 pdo_pgsql intl zip mbstring pcntl gd \
    && rm -rf /var/lib/apt/lists/* \
    && useradd --uid 1000 --create-home app
COPY --from=composer-bin /usr/bin/composer /usr/local/bin/composer
COPY --from=docker-bin /usr/local/bin/docker /usr/local/bin/docker
COPY --from=docker-bin /usr/local/libexec/docker/cli-plugins/docker-buildx /usr/local/libexec/docker/cli-plugins/docker-buildx
WORKDIR /var/www/html
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-interaction --prefer-dist --no-progress
COPY app ./app
COPY bootstrap ./bootstrap
COPY config ./config
COPY database ./database
COPY lang ./lang
COPY routes ./routes
COPY resources ./resources
COPY public ./public
COPY artisan ./artisan
COPY docker/pdf-inspector /opt/inspectors/pdf
COPY docker/file-processor /opt/inspectors/file
COPY docker/demo/entrypoint.sh /usr/local/bin/demo-entrypoint
COPY docker/demo/php.ini /usr/local/etc/php/conf.d/demo.ini
COPY docker/demo/file-check.php /opt/demo/file-check.php
COPY docker/demo/storage-backup-check.sh /opt/demo/storage-backup-check.sh
COPY --from=assets /build/public/build ./public/build
RUN mkdir -p storage/app/candidate-files storage/app/clamav-definitions storage/app/pdf-inspection storage/app/file-processing \
    storage/app/upload-staging storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && composer dump-autoload --no-dev --optimize --no-interaction \
    && chmod 0755 /usr/local/bin/demo-entrypoint \
    && chown -R app:app storage bootstrap/cache
USER app
EXPOSE 8000
ENTRYPOINT ["demo-entrypoint"]
CMD ["php", "artisan", "serve", "--host=0.0.0.0", "--port=8000", "--no-reload"]
