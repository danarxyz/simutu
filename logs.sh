#!/usr/bin/env bash
# logs.sh - grep log error dari container app
# pakai: ./logs.sh [jumlah baris] [kata kunci]
# contoh: ./logs.sh 300 exception

LINES="${1:-200}"
KEYWORD="${2:-error}"

echo "== docker logs (app) =="
sudo docker compose logs --tail="$LINES" app 2>&1 | grep -i "$KEYWORD"

echo
echo "== laravel.log =="
sudo docker compose exec -T app grep -i "$KEYWORD" storage/logs/laravel.log | tail -n "$LINES"
