# syntax=docker/dockerfile:1.7

FROM php:8.4-fpm-bookworm AS php-ext-builder

RUN apt-get update && apt-get install -y --no-install-recommends \
    libicu-dev \
    libpng-dev \
    libjpeg62-turbo-dev \
    libfreetype6-dev \
    libwebp-dev \
    libzip-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp \
    && docker-php-ext-install -j"$(nproc)" \
        pdo_mysql \
        intl \
        gd \
        bcmath \
        zip \
        pcntl \
        opcache \
        exif \
    && pecl install redis \
    && docker-php-ext-enable redis \
    && rm -rf /var/lib/apt/lists/*

FROM php:8.4-cli-bookworm AS vendor-builder

COPY --from=php-ext-builder /usr/local/lib/php/extensions/ /usr/local/lib/php/extensions/
COPY --from=php-ext-builder /usr/local/etc/php/conf.d/ /usr/local/etc/php/conf.d/
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

RUN apt-get update && apt-get install -y --no-install-recommends \
    libicu72 \
    libpng16-16 \
    libjpeg62-turbo \
    libfreetype6 \
    libwebp7 \
    libzip4 \
    && rm -rf /var/lib/apt/lists/*

WORKDIR /var/www/html

COPY composer.json composer.lock artisan ./
COPY app ./app
COPY bootstrap ./bootstrap
COPY config ./config
COPY database ./database
COPY lang ./lang
COPY modules ./modules
COPY public ./public
COPY resources ./resources
COPY routes ./routes

RUN mkdir -p \
        storage/framework/cache/data \
        storage/framework/sessions \
        storage/framework/views \
        storage/logs \
        bootstrap/cache

RUN composer install \
    --no-dev \
    --no-interaction \
    --prefer-dist \
    --optimize-autoloader

FROM node:22-bookworm-slim AS assets-builder

WORKDIR /var/www/html

COPY package.json package-lock.json vite.config.js ./
RUN npm ci

COPY resources ./resources
COPY modules ./modules
RUN npm run build

FROM php:8.4-fpm-bookworm AS final

RUN apt-get update \
    && apt-get upgrade -y --no-install-recommends \
    && apt-get install -y --no-install-recommends \
        libicu72 \
        libpng16-16 \
        libjpeg62-turbo \
        libfreetype6 \
        libwebp7 \
        libzip4 \
    && apt-get clean \
    && rm -rf /var/lib/apt/lists/*

COPY --from=php-ext-builder /usr/local/lib/php/extensions/ /usr/local/lib/php/extensions/
COPY --from=php-ext-builder /usr/local/etc/php/conf.d/ /usr/local/etc/php/conf.d/

COPY deploy/docker/php/php.ini /usr/local/etc/php/conf.d/99-darsora.ini
COPY deploy/docker/php/fpm.conf /usr/local/etc/php-fpm.d/zz-darsora.conf
COPY deploy/docker/php/entrypoint.sh /usr/local/bin/darsora-entrypoint
RUN chmod +x /usr/local/bin/darsora-entrypoint

WORKDIR /var/www/html

COPY --chown=www-data:www-data artisan composer.json composer.lock ./
COPY --chown=www-data:www-data app ./app
COPY --chown=www-data:www-data bootstrap ./bootstrap
COPY --chown=www-data:www-data config ./config
COPY --chown=www-data:www-data database ./database
COPY --chown=www-data:www-data lang ./lang
COPY --chown=www-data:www-data modules ./modules
COPY --chown=www-data:www-data public ./public
COPY --chown=www-data:www-data resources ./resources
COPY --chown=www-data:www-data routes ./routes
COPY --chown=www-data:www-data --from=vendor-builder /var/www/html/vendor ./vendor
COPY --chown=www-data:www-data --from=vendor-builder /var/www/html/bootstrap/cache ./bootstrap/cache
COPY --chown=www-data:www-data --from=assets-builder /var/www/html/public/build ./public/build

RUN mkdir -p \
        storage/app/private \
        storage/app/tmp \
        storage/framework/cache/data \
        storage/framework/sessions \
        storage/framework/views \
        storage/logs \
        bootstrap/cache \
        /shared-public \
    && chown -R www-data:www-data storage bootstrap/cache /shared-public

USER www-data

EXPOSE 9000

ENTRYPOINT ["/usr/local/bin/darsora-entrypoint"]
CMD ["web"]
