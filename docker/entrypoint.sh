#!/bin/sh
set -e
php artisan package:discover --ansi
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan storage:link 2>/dev/null || true
# Jalankan migration otomatis tiap start. --isolated pakai atomic lock (Redis)
# sehingga walau app/horizon/scheduler start bersamaan, hanya satu yang migrate;
# sisanya skip. Tanpa --force migrate akan minta konfirmasi interaktif dan hang.
# set -e di atas membuat boot gagal kalau migration error (fail-fast), supaya
# tidak ada kondisi "kode jalan tapi kolom belum ada".
php artisan migrate --force --isolated
exec "$@"
