# syntax=docker/dockerfile:1.7

############################################################
# base — runtime PHP + extensions (dipakai dev & prod)
############################################################
FROM php:8.4-fpm-alpine AS base

ADD https://github.com/mlocati/docker-php-extension-installer/releases/latest/download/install-php-extensions /usr/local/bin/
RUN chmod +x /usr/local/bin/install-php-extensions \
    && install-php-extensions \
        pdo_pgsql pgsql mbstring exif pcntl bcmath gd zip intl opcache redis imagick

# ghostscript: PdfNormalizer menulis ulang PDF unggahan Kamus yang tidak terbaca
# FPDI. Selama ini ia hanya ikut terpasang sebagai dependensi imagemagick-pdf;
# kalau dependensi itu berubah, unggahan cover dari Word/Canva kembali ditolak.
RUN apk add --no-cache git curl unzip postgresql-client su-exec ghostscript

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www

# revalidate_freq=60: source ada di bind mount 9p (host Windows), dan satu
# stat pass atas vendor/ saja makan ~3,5 detik di sana. Dengan freq 2 detik
# ongkos itu terbayar berulang kali tiap request dan setiap halaman jadi
# ~3 detik. 60 detik menekannya ke ~1 detik; harganya, perubahan file baru
# terlihat dalam semenit. Kalau butuh langsung: `docker compose restart app`.
#
# realpath_cache dinaikkan karena alasan yang sama: resolusi path adalah
# operasi yang paling mahal di 9p, dan Filament menyentuh ribuan file.
#
# upload_max_filesize/post_max_size: default PHP 2M/8M menolak unggahan Kamus
# (cover, lembar pengesahan, peraturan direktur) yang divalidasi aplikasi
# sampai 10 MB. PHP membuang berkasnya sebelum Laravel melihatnya, jadi tidak
# ada pesan kesalahan sama sekali dan unggahan tampak berhenti begitu saja.
RUN { \
      echo 'memory_limit=512M'; \
      echo 'max_execution_time=120'; \
      echo 'upload_max_filesize=12M'; \
      echo 'post_max_size=13M'; \
      echo 'opcache.enable=1'; \
      echo 'opcache.memory_consumption=256'; \
      echo 'opcache.interned_strings_buffer=16'; \
      echo 'opcache.max_accelerated_files=20000'; \
      echo 'opcache.validate_timestamps=1'; \
      echo 'opcache.revalidate_freq=60'; \
      echo 'realpath_cache_size=8M'; \
      echo 'realpath_cache_ttl=600'; \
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

# Salinan kedua aset Vite di luar public/. Di staging/production public/build
# di-share ke nginx lewat named volume, dan named volume TIDAK ikut disegarkan
# saat image dibangun ulang — Docker hanya mengisinya sekali, saat volume masih
# kosong. Tanpa salinan ini, deploy berikutnya menyajikan aset lama bersama kode
# baru. entrypoint menyalin ulang dari sini tiap start.
COPY --from=assets --chown=www-data:www-data /app/public/build /opt/vite-build

RUN chown -R www-data:www-data storage bootstrap/cache \
    && chmod -R 775 storage bootstrap/cache

COPY docker/entrypoint.sh /usr/local/bin/entrypoint
RUN chmod +x /usr/local/bin/entrypoint

# Pool php-fpm; nama "zz-" supaya menimpa www.conf bawaan. `-t` menggagalkan
# build kalau konfigurasinya salah, bukan saat container sudah menggantikan yang lama.
COPY docker/php-fpm/zz-simutu-pool.conf /usr/local/etc/php-fpm.d/zz-simutu-pool.conf
RUN php-fpm -t

USER www-data
EXPOSE 9000
ENTRYPOINT ["entrypoint"]
CMD ["php-fpm"]
