#!/usr/bin/env bash
#
# Membaca log aplikasi dari dalam container.
#
#   ./logs.sh                          100 baris terakhir hari ini
#   ./logs.sh error                    saring kata kunci
#   ./logs.sh error 300                saring, dengan jumlah baris
#   ./logs.sh error 300 2026-09-10     tanggal tertentu
#   ./logs.sh error 300 semua          seluruh hari yang tersimpan
#   ./logs.sh --daftar                 daftar tanggal log yang tersimpan
#   ./logs.sh --ikuti                  ikuti log yang masuk secara langsung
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

TODAY_FILE='storage/logs/laravel-$(date +%F).log'

if [ "${1:-}" = '--daftar' ]; then
    echo 'Tanggal log yang tersimpan:'
    "${COMPOSE[@]}" exec -T app sh -c 'ls -lh storage/logs/laravel-*.log 2>/dev/null' \n        || echo '  (belum ada berkas log)'
    exit 0
fi

if [ "${1:-}" = '--ikuti' ] || [ "${1:-}" = '-f' ]; then
    echo 'Mengikuti log. Lakukan aksi yang bermasalah sekarang, lalu Ctrl-C.'
    echo
    "${COMPOSE[@]}" exec -T app sh -c "touch $TODAY_FILE; tail -f -n 0 $TODAY_FILE"
    exit 0
fi

KEYWORD="${1:-}"
LINES="${2:-100}"
WHEN="${3:-}"

# Log dipecah satu berkas per hari. Membaca hari ini saja akan melewatkan
# kejadian yang baru dilaporkan hari ini tetapi terjadi kemarin atau lebih lama.
case "$WHEN" in
    '')    LOG_FILE="$TODAY_FILE"                     ; LABEL='hari ini' ;;
    semua) LOG_FILE='storage/logs/laravel-*.log'      ; LABEL='semua hari' ;;
    *)     LOG_FILE="storage/logs/laravel-${WHEN}.log"; LABEL="$WHEN" ;;
esac

echo "== Log aplikasi (${LABEL}) =="
if [ -n "$KEYWORD" ]; then
    "${COMPOSE[@]}" exec -T app sh -c "grep -ih -- '$KEYWORD' $LOG_FILE 2>/dev/null | tail -n $LINES" \
        || echo "  (tidak ada baris memuat \"$KEYWORD\")"
else
    "${COMPOSE[@]}" exec -T app sh -c "tail -q -n $LINES $LOG_FILE 2>/dev/null" \
        || echo '  (tidak ada log untuk rentang itu)'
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
