FROM php:8.4-fpm-alpine AS php-base
RUN apk add --no-cache libpq icu-libs libpng freetype libjpeg-turbo libwebp oniguruma libzip \
    && apk add --no-cache --virtual .build-deps $PHPIZE_DEPS postgresql-dev icu-dev libpng-dev freetype-dev libjpeg-turbo-dev libwebp-dev oniguruma-dev libzip-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp \
    && docker-php-ext-install -j$(nproc) pdo_pgsql intl gd opcache pcntl mbstring zip \
    && apk del .build-deps
WORKDIR /var/www/html
COPY docker/php.ini /usr/local/etc/php/conf.d/event.ini
COPY docker/fpm.conf /usr/local/etc/php-fpm.d/zz-event.conf
COPY docker/admission-fpm.conf /usr/local/etc/php-fpm.d/zz-admission.conf

FROM php-base AS vendor
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
COPY composer.json composer.lock ./
RUN composer install --no-dev --prefer-dist --no-interaction --no-scripts --no-autoloader
COPY . .
RUN composer dump-autoload --no-dev --optimize

FROM node:22-alpine AS frontend
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci
COPY resources ./resources
COPY public ./public
COPY vite.config.js tsconfig.json ./
RUN npm run check && npm run build

FROM php-base AS app
COPY --from=vendor --chown=www-data:www-data /var/www/html /var/www/html
COPY --from=frontend --chown=www-data:www-data /app/public/build ./public/build
RUN mkdir -p storage/app/private storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && chmod 700 storage/app/private \
    && chown -R www-data:www-data storage bootstrap/cache
USER www-data
EXPOSE 9000
CMD ["php-fpm"]

FROM nginx:1.28-alpine AS web
COPY docker/nginx.conf /etc/nginx/conf.d/default.conf
COPY docker/laravel-fastcgi.conf /etc/nginx/laravel-fastcgi.conf
COPY --from=app /var/www/html/public /var/www/html/public
EXPOSE 80
