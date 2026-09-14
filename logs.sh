#!/usr/bin/env bash
#
# Membaca log aplikasi dari dalam container.
#
#   ./logs.sh                      100 baris terakhir, apa adanya
#   ./logs.sh error                saring kata kunci
#   ./logs.sh error 300            saring, dengan jumlah baris
#   ./logs.sh --ikuti              ikuti log yang masuk secara langsung
#
# Log memakai channel `daily`, jadi berkasnya bernama laravel-YYYY-MM-DD.log,
# bukan laravel.log. Versi sebelumnya menunjuk laravel.log, berkas yang tidak
# pernah ada, sehingga grep selalu kosong tanpa mengeluh — terbaca sebagai
# "tidak ada error" padahal tidak ada yang pernah dibaca.

set -uo pipefail

cd "$(dirname "$0")"

COMPOSE=(docker compose)
if [ -f docker-compose.staging.yml ] && grep -qE '^APP_ENV=(production|staging)' .env 2>/dev/null; then
    COMPOSE=(docker compose -f docker-compose.yml -f docker-compose.staging.yml)
fi

LOG_FILE='storage/logs/laravel-$(date +%F).log'

if [ "${1:-}" = '--ikuti' ] || [ "${1:-}" = '-f' ]; then
    echo 'Mengikuti log. Lakukan aksi yang bermasalah sekarang, lalu Ctrl-C.'
    echo
    "${COMPOSE[@]}" exec -T app sh -c "touch $LOG_FILE; tail -f -n 0 $LOG_FILE"
    exit 0
fi

KEYWORD="${1:-}"
LINES="${2:-100}"

echo '== Log aplikasi hari ini =='
if [ -n "$KEYWORD" ]; then
    "${COMPOSE[@]}" exec -T app sh -c "grep -i -- '$KEYWORD' $LOG_FILE 2>/dev/null | tail -n $LINES" \
        || echo "  (tidak ada baris memuat \"$KEYWORD\")"
else
    "${COMPOSE[@]}" exec -T app sh -c "tail -n $LINES $LOG_FILE 2>/dev/null" \
        || echo '  (belum ada log hari ini)'
fi

echo
echo '== Log container =='
# Kesalahan yang terjadi sebelum Laravel sempat boot tidak pernah masuk
# storage/logs; satu-satunya jejaknya ada di sini.
if [ -n "$KEYWORD" ]; then
    "${COMPOSE[@]}" logs --tail "$LINES" app 2>&1 | grep -i -- "$KEYWORD" \
        || echo "  (tidak ada baris memuat \"$KEYWORD\")"
else
    "${COMPOSE[@]}" logs --tail "$LINES" app 2>&1
fi
