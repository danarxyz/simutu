#!/bin/sh
set -e
php artisan package:discover --ansi
# config/route/view cache dilewati di luar production: config:cache membekukan
# DB_CONNECTION dkk ke .env saat cache dibuat, sehingga override runtime
# (mis. phpunit.xml DB_CONNECTION=sqlite untuk testing) diabaikan total dan
# RefreshDatabase pada test suite bisa nyasar ke database asli.
# filament:optimize memetakan panel, resource, dan ikon Blade sekali di muka;
# tanpa itu setiap request memindai ulang direktori. Di luar production cache
# ini dilewati supaya resource baru langsung terlihat tanpa restart.
if [ "$APP_ENV" = "production" ]; then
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
