# syntax=docker/dockerfile:1.7

############################################################
# base — runtime PHP + extensions (dipakai dev & prod)
############################################################
FROM php:8.4-fpm-alpine AS base

ADD https://github.com/mlocati/docker-php-extension-installer/releases/latest/download/install-php-extensions /usr/local/bin/
RUN chmod +x /usr/local/bin/install-php-extensions \
    && install-php-extensions \
        pdo_pgsql pgsql mbstring exif pcntl bcmath gd zip intl opcache redis imagick

RUN apk add --no-cache git curl unzip postgresql-client su-exec

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www

RUN { \
      echo 'memory_limit=512M'; \
      echo 'max_execution_time=120'; \
      echo 'opcache.enable=1'; \
      echo 'opcache.memory_consumption=256'; \
      echo 'opcache.interned_strings_buffer=16'; \
      echo 'opcache.max_accelerated_files=20000'; \
      echo 'opcache.validate_timestamps=1'; \
      echo 'opcache.revalidate_freq=2'; \
    } > /usr/local/etc/php/conf.d/zz-app.ini

############################################################
# development — dipakai docker-compose (source via bind mount)
############################################################
FROM base AS development
EXPOSE 9000
CMD ["php-fpm"]

############################################################
# vendor — dependency prod (no-dev, tanpa script saat build)
############################################################
FROM base AS vendor
COPY composer.json composer.lock* ./
RUN COMPOSER_MEMORY_LIMIT=-1 composer install \
        --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction
COPY . .
RUN composer dump-autoload --optimize --no-scripts --no-dev

############################################################
# assets — build frontend (Vite)
############################################################
FROM node:22-alpine AS assets
WORKDIR /app
COPY package.json package-lock.json* ./
RUN npm ci
COPY vite.config.* ./
COPY --from=vendor /var/www/vendor ./vendor
COPY resources ./resources
COPY public ./public
RUN npm run build

############################################################
# production — image slim, non-root, discovery saat start
############################################################
FROM base AS production
RUN echo 'opcache.validate_timestamps=0' >> /usr/local/etc/php/conf.d/zz-app.ini \
    && rm -f /usr/local/bin/install-php-extensions

COPY --chown=www-data:www-data . .
COPY --from=vendor --chown=www-data:www-data /var/www/vendor ./vendor
COPY --from=assets --chown=www-data:www-data /app/public/build ./public/build

RUN chown -R www-data:www-data storage bootstrap/cache \
    && chmod -R 775 storage bootstrap/cache

COPY docker/entrypoint.sh /usr/local/bin/entrypoint
RUN chmod +x /usr/local/bin/entrypoint

USER www-data
EXPOSE 9000
ENTRYPOINT ["entrypoint"]
CMD ["php-fpm"]
