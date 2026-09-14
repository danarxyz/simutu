#!/usr/bin/env bash
#
# Mencari tahu kenapa sebuah indikator tidak muncul di layar Input Harian.
#
#   ./diagnosa-indikator.sh                  semua unit, bulan berjalan
#   ./diagnosa-indikator.sh ICU              satu unit
#   ./diagnosa-indikator.sh ICU 2026 9       unit, tahun, bulan tertentu
#
# Logikanya ada di diagnosa-indikator.php. Berkas itu disalin ke dalam
# container, bukan dijalankan dari repo: overlay produksi tidak mem-bind-mount
# source, jadi berkas baru di host tidak terlihat dari dalam container sampai
# image dibangun ulang.

set -euo pipefail

cd "$(dirname "$0")"

UNIT="${1:-}"
YEAR="${2:-$(date +%Y)}"
MONTH="${3:-$(date +%-m)}"

[ -f diagnosa-indikator.php ] || {
    echo "diagnosa-indikator.php tidak ada di $(pwd)." >&2
    exit 1
}

COMPOSE=(docker compose)
if [ -f docker-compose.staging.yml ] && grep -qE '^APP_ENV=(production|staging)' .env 2>/dev/null; then
    COMPOSE=(docker compose -f docker-compose.yml -f docker-compose.staging.yml)
fi

# /tmp di dalam container: berkasnya sementara dan hilang saat container diganti,
# yang memang diinginkan untuk alat diagnosa.
"${COMPOSE[@]}" exec -T app sh -c 'cat > /tmp/diagnosa-indikator.php' < diagnosa-indikator.php

"${COMPOSE[@]}" exec -T \
    -e DIAG_UNIT="$UNIT" \
    -e DIAG_YEAR="$YEAR" \
    -e DIAG_MONTH="$MONTH" \
    app php artisan tinker /tmp/diagnosa-indikator.php
