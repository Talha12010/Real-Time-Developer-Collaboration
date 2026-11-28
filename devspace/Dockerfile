# syntax=docker/dockerfile:1.7

FROM node:22-alpine AS assets

WORKDIR /app

ARG VITE_APP_NAME=DevSpace
ARG VITE_REVERB_APP_KEY
ARG VITE_REVERB_HOST
ARG VITE_REVERB_PORT
ARG VITE_REVERB_SCHEME

ENV VITE_APP_NAME=${VITE_APP_NAME} \
    VITE_REVERB_APP_KEY=${VITE_REVERB_APP_KEY} \
    VITE_REVERB_HOST=${VITE_REVERB_HOST} \
    VITE_REVERB_PORT=${VITE_REVERB_PORT} \
    VITE_REVERB_SCHEME=${VITE_REVERB_SCHEME}

COPY package.json package-lock.json ./
RUN npm ci --no-audit --no-fund

COPY vite.config.js tsconfig.json components.json ./
COPY resources ./resources
COPY public ./public

RUN npm run build

FROM composer:2 AS vendor

WORKDIR /app

COPY composer.json composer.lock ./
RUN composer install \
    --no-dev \
    --no-interaction \
    --no-scripts \
    --no-autoloader \
    --prefer-dist \
    --no-progress \
    && composer dump-autoload --optimize --no-dev --no-scripts

FROM php:8.4-fpm-alpine AS app

RUN apk add --no-cache docker-cli libzip sqlite-libs \
    && apk add --no-cache --virtual .build-deps $PHPIZE_DEPS libzip-dev sqlite-dev \
    && docker-php-ext-install -j"$(nproc)" pdo_mysql pdo_sqlite pcntl bcmath opcache sockets zip \
    && apk del .build-deps

COPY docker/php/php.ini /usr/local/etc/php/conf.d/99-devspace.ini
COPY docker/php/entrypoint.sh /usr/local/bin/devspace-entrypoint

RUN chmod +x /usr/local/bin/devspace-entrypoint

WORKDIR /var/www/html

COPY --from=vendor /app/vendor ./vendor
COPY . .

RUN mkdir -p \
        storage/app/public \
        storage/app/workspaces \
        storage/framework/cache/data \
        storage/framework/sessions \
        storage/framework/views \
        storage/logs \
        bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache public \
    && chmod -R ug+rwX storage bootstrap/cache

USER www-data

EXPOSE 9000

HEALTHCHECK --interval=30s --timeout=5s --start-period=20s --retries=3 \
    CMD php -r '$s = @fsockopen("127.0.0.1", 9000); exit($s ? 0 : 1);'

ENTRYPOINT ["devspace-entrypoint"]
CMD ["php-fpm"]

FROM nginx:1.27-alpine AS web

COPY --from=assets /app/public /var/www/html/public
COPY docker/nginx/default.conf /etc/nginx/conf.d/default.conf

EXPOSE 80

HEALTHCHECK --interval=30s --timeout=5s --start-period=10s --retries=3 \
    CMD wget -qO- http://127.0.0.1/up || exit 1
