#!/usr/bin/env bash
# Verifies an .env file against the Layer 5 (Environment & Secrets) checklist
# in docs/ops/production-checklist.md. Read-only, makes no changes.
#
# Usage: docker/check-env-security.sh [path/to/.env]
# Defaults to .env in the repo root.

set -euo pipefail

ENV_FILE="${1:-.env}"

if [[ ! -f "$ENV_FILE" ]]; then
    echo "File tidak ditemukan: $ENV_FILE" >&2
    exit 1
fi

get() {
    grep -E "^${1}=" "$ENV_FILE" | tail -1 | cut -d'=' -f2- | tr -d '"' || true
}

pass=0
fail=0
warn=0

check() {
    local id="$1" desc="$2" status="$3"
    case "$status" in
        pass) printf '✅ %-5s %s\n' "$id" "$desc"; pass=$((pass + 1)) ;;
        fail) printf '❌ %-5s %s\n' "$id" "$desc"; fail=$((fail + 1)) ;;
        warn) printf '⚠️  %-5s %s\n' "$id" "$desc"; warn=$((warn + 1)) ;;
    esac
}

echo "Mengecek: $ENV_FILE"
echo "---"

[[ "$(get APP_DEBUG)" == "false" ]] && check 5.1 "APP_DEBUG=false" pass || check 5.1 "APP_DEBUG harus false (sekarang: $(get APP_DEBUG))" fail

[[ "$(get APP_ENV)" == "production" ]] && check 5.2 "APP_ENV=production" pass || check 5.2 "APP_ENV harus production (sekarang: $(get APP_ENV))" warn

[[ -n "$(get APP_KEY)" ]] && check 5.3 "APP_KEY sudah di-generate" pass || check 5.3 "APP_KEY kosong" fail

[[ "$(get LOG_LEVEL)" == "error" ]] && check 5.4 "LOG_LEVEL=error" pass || check 5.4 "LOG_LEVEL sebaiknya error, bukan debug (sekarang: $(get LOG_LEVEL))" warn

[[ "$(get LOG_STACK)" == "daily" ]] && check 5.5 "LOG_STACK=daily" pass || check 5.5 "LOG_STACK harus daily, bukan single (sekarang: $(get LOG_STACK))" fail

[[ "$(get SESSION_DRIVER)" == "redis" ]] && check 5.6 "SESSION_DRIVER=redis" pass || check 5.6 "SESSION_DRIVER sebaiknya redis (sekarang: $(get SESSION_DRIVER))" warn

[[ "$(get SESSION_SECURE_COOKIE)" == "true" ]] && check 5.7 "SESSION_SECURE_COOKIE=true" pass || check 5.7 "SESSION_SECURE_COOKIE harus true (sekarang: $(get SESSION_SECURE_COOKIE))" fail

[[ "$(get SESSION_LIFETIME)" == "120" ]] && check 5.8 "SESSION_LIFETIME=120" pass || check 5.8 "SESSION_LIFETIME sebaiknya 120 (sekarang: $(get SESSION_LIFETIME))" warn

redis_pass="$(get REDIS_PASSWORD)"
[[ -n "$redis_pass" && "$redis_pass" != "null" ]] && check 5.9 "REDIS_PASSWORD di-set" pass || check 5.9 "REDIS_PASSWORD kosong/null" fail

# SIMUTU tidak menjalankan Postgres sendiri; yang dipegangnya adalah kredensial
# user `simutu_user` ke Postgres milik shared-infrastructure.
db_pass="$(get DB_PASSWORD)"
[[ ${#db_pass} -ge 24 ]] && check 5.10 "DB_PASSWORD >= 24 karakter" pass || check 5.10 "DB_PASSWORD terlalu pendek (${#db_pass} karakter, minimal 24)" fail

[[ -n "$(get KAIWA_API_KEY)" ]] && check 5.11 "KAIWA_API_KEY di-isi" pass || check 5.11 "KAIWA_API_KEY kosong" warn

# SIMUTU tidak mengirim email (MAIL_MAILER=log) dan tidak memakai Cloudflare R2
# (lihat AGENTS.md), jadi pemeriksaan MAIL_HOST, BACKUP_NOTIFICATION_EMAIL, dan
# CLOUDFLARE_R2_* yang dulu ada di sini selalu merah tanpa arti dan dihapus.

# Arsip backup berisi data mutu RS dan lampiran unggahan; jangan biarkan tanpa
# enkripsi.
backup_pass="$(get BACKUP_ARCHIVE_PASSWORD)"
[[ ${#backup_pass} -ge 16 ]] && check 5.13 "BACKUP_ARCHIVE_PASSWORD >= 16 karakter" pass || check 5.13 "BACKUP_ARCHIVE_PASSWORD kosong/pendek (${#backup_pass} karakter, minimal 16) — backup tidak terenkripsi" fail

[[ -n "$(get HEARTBEAT_URL)" ]] && check 5.14 "HEARTBEAT_URL di-set (monitor eksternal)" pass || check 5.14 "HEARTBEAT_URL kosong — tidak ada yang tahu kalau scheduler/Redis/Horizon mati" warn

same_site="$(get SESSION_SAME_SITE)"
[[ -z "$same_site" || "$same_site" == "lax" ]] && check 5.16 "SESSION_SAME_SITE=lax (atau default)" pass || check 5.16 "SESSION_SAME_SITE bukan lax (sekarang: $same_site)" warn

echo "---"
echo "Lolos: $pass | Peringatan: $warn | Gagal: $fail"

[[ $fail -gt 0 ]] && exit 1
exit 0
