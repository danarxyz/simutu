#!/bin/sh
set -e

# public/build di-share ke nginx lewat named volume (lihat docker-compose.staging.yml).
# Docker hanya mengisi named volume sekali, saat volume masih kosong — build image
# berikutnya TIDAK menyegarkannya. Tanpa penyalinan ulang di sini, deploy kedua dan
# seterusnya menyajikan aset Vite lama bersama kode baru, dan gejalanya berupa
# halaman rusak yang tidak menunjuk penyebabnya sama sekali.
if [ -d /opt/vite-build ]; then
    rm -rf /var/www/public/build/*
    cp -a /opt/vite-build/. /var/www/public/build/
fi

php artisan package:discover --ansi
# config/route/view cache hanya untuk production dan staging (keduanya memakai
# image production). Di luar itu dilewati: config:cache membekukan
# DB_CONNECTION dkk ke .env saat cache dibuat, sehingga override runtime
# (mis. phpunit.xml DB_CONNECTION=sqlite untuk testing) diabaikan total dan
# RefreshDatabase pada test suite bisa nyasar ke database asli.
# filament:optimize memetakan panel, resource, dan ikon Blade sekali di muka;
# tanpa itu setiap request memindai ulang direktori. Di dev lokal cache ini
# dilewati supaya resource baru langsung terlihat tanpa restart.
if [ "$APP_ENV" = "production" ] || [ "$APP_ENV" = "staging" ]; then
    php artisan config:cache
    php artisan route:cache
    php artisan view:cache
    php artisan filament:optimize
else
    php artisan config:clear
    php artisan route:clear
    php artisan view:clear
    php artisan filament:optimize-clear
fi
php artisan storage:link 2>/dev/null || true
# Jalankan migration otomatis tiap start. --isolated pakai atomic lock (Redis)
# sehingga walau app/horizon/scheduler start bersamaan, hanya satu yang migrate;
# sisanya skip. Tanpa --force migrate akan minta konfirmasi interaktif dan hang.
# set -e di atas membuat boot gagal kalau migration error (fail-fast), supaya
# tidak ada kondisi "kode jalan tapi kolom belum ada".
php artisan migrate --force --isolated
exec "$@"
