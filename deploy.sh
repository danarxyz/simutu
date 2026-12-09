#!/usr/bin/env bash
#
# Deploy SIMUTU ke server produksi.
#
#   ./deploy.sh              tarik perubahan, build ulang, verifikasi
#   ./deploy.sh --no-build   hanya restart (untuk perubahan .env atau nginx)
#   ./deploy.sh --no-pull    build ulang dari kode yang sudah ada
#   ./deploy.sh --no-backup  lewati backup database pra-deploy (darurat saja)
#
# YANG TIDAK PERNAH DILAKUKAN SKRIP INI:
#   - menghapus volume (`down -v`, `docker volume rm`) — storage dan
#     bootstrap/cache ada di sana
#   - migrate:fresh, migrate:reset, migrate:refresh, db:wipe
#   - db:seed — AdminUserSeeder memakai firstOrCreate() dengan username 'admin';
#     karena akun admin sudah diganti namanya, seeding ulang akan membuat user
#     admin KEDUA dengan password acak yang tidak pernah ditampilkan
#   - menyentuh .env
#
# Migrasi TIDAK dijalankan skrip ini, melainkan oleh docker/entrypoint.sh saat
# container start (`migrate --force --isolated`). Lock atomiknya memastikan
# hanya satu dari app/worker/scheduler yang menjalankannya.

set -euo pipefail

COMPOSE=(docker compose -f docker-compose.yml -f docker-compose.staging.yml)
PHP_SERVICES=(app worker scheduler)

DO_BUILD=1
DO_PULL=1
DO_BACKUP=1

for arg in "$@"; do
    case "$arg" in
        --no-build) DO_BUILD=0 ;;
        --no-pull)  DO_PULL=0 ;;
        --no-backup) DO_BACKUP=0 ;;
        -h|--help)  sed -n '2,25p' "$0" | sed 's/^# \{0,1\}//'; exit 0 ;;
        *) echo "Argumen tidak dikenal: $arg (pakai --help)" >&2; exit 2 ;;
    esac
done

if [ -t 1 ]; then
    R=$'\e[31m'; G=$'\e[32m'; Y=$'\e[33m'; B=$'\e[1m'; N=$'\e[0m'
else
    R=''; G=''; Y=''; B=''; N=''
fi

step() { printf '\n%s==> %s%s\n' "$B" "$1" "$N"; }
ok()   { printf '  %s✓%s %s\n' "$G" "$N" "$1"; }
warn() { printf '  %s!%s %s\n' "$Y" "$N" "$1"; }
fail() { printf '\n  %sGAGAL:%s %s\n\n' "$R" "$N" "$1" >&2; exit 1; }

cd "$(dirname "$0")"

# ─────────────────────────────────────────────────────────────────
# 1. Preflight — semua diperiksa SEBELUM ada yang diubah
# ─────────────────────────────────────────────────────────────────
step 'Pemeriksaan awal'

[ -f artisan ] && [ -f docker-compose.staging.yml ] \
    || fail 'Bukan direktori root SIMUTU.'

[ -f .env ] || fail '.env tidak ada. Salin dari .env.staging.example lalu isi nilainya.'

# Container berjalan sebagai www-data (uid 82) dan bukan pemilik berkas di host.
# .env bermode 600/640 tidak terbaca, dan Laravel TIDAK mengeluh — ia diam-diam
# memakai seluruh nilai default, lalu setiap halaman membalas HTTP 500 dengan
# RedisException seolah Redis yang bermasalah.
env_mode="$(stat -c '%a' .env 2>/dev/null || true)"
if [[ "$env_mode" =~ ^[0-7]{3,4}$ ]]; then
    if [ "$(( 8#$env_mode & 0004 ))" -eq 0 ]; then
        fail ".env bermode ${env_mode}, tidak terbaca container (berjalan sebagai uid 82).
         Perbaiki: chmod 644 .env"
    fi
    ok ".env terbaca container (mode ${env_mode})"
else
    # stat -c hanya ada di coreutils GNU. Kalau tidak bisa dibaca, jangan
    # diam-diam dianggap lolos — pemeriksaan ini menjaga penyebab 500 yang
    # gejalanya menyesatkan.
    warn 'Izin .env tidak dapat diperiksa di sistem ini. Pastikan mode 644.'
fi

# `sudo git pull` membuat berkas di .git milik root. Git berikutnya tanpa sudo
# gagal menulis object, orang menambah sudo lagi, dan kondisinya makin dalam.
# Memeriksa .git paling luar saja tidak cukup: direktori induk bisa tetap milik
# user sementara object di dalamnya sudah milik root, dan itulah yang bikin
# `git pull` mati dengan "insufficient permission for adding an object".
me="$(id -un)"
foreign="$(find . -name node_modules -prune -o -not -user "$me" -print -quit 2>/dev/null || true)"

if [ -n "$foreign" ]; then
    owner="$(stat -c '%U' "$foreign" 2>/dev/null || echo '?')"
    warn "Ada berkas milik ${owner}, bukan ${me} (contoh: ${foreign})."
    warn 'Kemungkinan pernah dijalankan dengan sudo. Mengembalikan kepemilikan...'

    # Hanya mengubah metadata pemilik. Tidak ada isi berkas yang tersentuh.
    if sudo -n chown -R "${me}:$(id -gn)" . 2>/dev/null; then
        ok 'Kepemilikan dikembalikan'
    elif sudo chown -R "${me}:$(id -gn)" .; then
        ok 'Kepemilikan dikembalikan'
    else
        fail "Gagal mengembalikan kepemilikan. Jalankan manual lalu ulangi:
         sudo chown -R ${me}:$(id -gn) $(pwd)"
    fi
fi

# Container berjalan sebagai uid 82 dan menulis ke dua direktori ini. Setelah
# chown di atas, berkasnya milik user host — yang menjaga container tetap bisa
# menulis adalah bit tulis grup, bukan pemiliknya.
chmod -R g+w storage bootstrap/cache 2>/dev/null || true

docker network inspect shared_infra_net >/dev/null 2>&1 \
    || fail 'Network shared_infra_net tidak ada. Jalankan stack shared-infrastructure-rspm lebih dulu.'
ok 'shared_infra_net tersedia'

app_env="$(grep -E '^APP_ENV=' .env | cut -d= -f2- | tr -d '\r')"

# Skrip ini memakai overlay produksi: image production, tanpa bind-mount source,
# Horizon menggantikan queue:work. Dijalankan di mesin pengembangan, ia akan
# me-recreate container dev dengan konfigurasi yang sama sekali berbeda.
if [ "$app_env" = 'local' ]; then
    fail "APP_ENV=local — ini mesin pengembangan, bukan server.
         Untuk lokal pakai: docker compose up -d"
fi

if [ "$app_env" != 'production' ]; then
    warn "APP_ENV=${app_env}. Di luar 'production', pengaman berikut TIDAK aktif:"
    warn '  migrate:fresh/db:wipe tidak diblokir, key:generate tidak diblokir,'
    warn '  dan worker mati saat Redis putus sesaat.'
    warn "  config/route/view cache tetap dibuat untuk 'staging'; nilai lain melewatinya."
fi

if [ "$DO_PULL" -eq 1 ] && ! git diff --quiet; then
    fail 'Ada perubahan lokal yang belum di-commit. Simpan dulu (git stash) supaya tidak tertimpa.'
fi

previous_commit="$(git rev-parse --short HEAD)"
ok "Commit saat ini: ${previous_commit}"

# ─────────────────────────────────────────────────────────────────
# 2. Tarik perubahan
# ─────────────────────────────────────────────────────────────────
if [ "$DO_PULL" -eq 1 ]; then
    step 'Menarik perubahan'
    # --ff-only: menolak kalau riwayat menyimpang, alih-alih membuat commit
    # merge tak terduga di server.
    # Keluaran git ditangkap supaya sebabnya bisa dibedakan. Melaporkan setiap
    # kegagalan pull sebagai "riwayat menyimpang" pernah mengirim orang
    # memperbaiki hal yang sama sekali tidak rusak.
    if ! pull_log="$(git pull --ff-only origin main 2>&1)"; then
        printf '%s
' "$pull_log"
        case "$pull_log" in
            *'insufficient permission'*|*'Permission denied'*|*'failed to write object'*)
                fail "Git tidak bisa menulis ke .git — masalah kepemilikan berkas, bukan riwayat.
         JANGAN pakai sudo git; itu yang menyebabkannya. Perbaiki lalu ulangi:
         sudo chown -R $(id -un):$(id -gn) $(pwd)" ;;
            *'Could not resolve host'*|*'unable to access'*|*'Connection timed out'*)
                fail 'Tidak bisa menghubungi GitLab. Periksa jaringan server.' ;;
            *'Authentication failed'*|*'could not read Username'*)
                fail 'Kredensial GitLab ditolak. Perbarui token akses.' ;;
            *'non-fast-forward'*|*'diverged'*|*'Not possible to fast-forward'*)
                fail "Riwayat lokal menyimpang dari origin/main. Ada commit di server yang tidak ada di remote.
         Periksa dengan: git log --oneline origin/main..HEAD" ;;
            *)
                fail 'git pull gagal. Sebabnya tercetak di atas.' ;;
        esac
    fi
    ok "Sekarang di $(git rev-parse --short HEAD)"
fi

# ─────────────────────────────────────────────────────────────────
# 2b. Backup database sebelum container diganti
# ─────────────────────────────────────────────────────────────────
# Migrasi dijalankan entrypoint OTOMATIS saat container baru start, dan
# `git reset --hard` di pesan rollback hanya mengembalikan kode — bukan skema
# atau data. Tanpa dump di titik ini, migrasi yang merusak hanya bisa dipulihkan
# dari backup 02:45, dan semua input sejak pagi hilang.
#
# Dijalankan di container app yang MASIH lama (sebelum `up`), memakai konfigurasi
# spatie/laravel-backup yang sama dengan backup harian. Awalan nama "pre-deploy-"
# membuatnya mudah dibedakan dari backup harian, dan backup:clean
# menghapusnya bersama backup lama lainnya.
if [ "$DO_BACKUP" -eq 1 ]; then
    step 'Backup database pra-deploy'
    if "${COMPOSE[@]}" ps --status running --services 2>/dev/null | grep -qx app; then
        backup_name="pre-deploy-$(date +%Y-%m-%d-%H-%M-%S)-${previous_commit}.zip"
        if "${COMPOSE[@]}" exec -T app php artisan backup:run --only-db --disable-notifications --filename="$backup_name" >/dev/null 2>&1; then
            ok "Database tercadangkan: ${backup_name}"
        else
            fail "Backup pra-deploy GAGAL, deploy dibatalkan sebelum ada yang diubah.
         Lihat sebabnya: ${COMPOSE[*]} exec -T app php artisan backup:run --only-db
         Kalau benar-benar darurat dan backup semalam masih baik: ./deploy.sh --no-backup"
        fi
    else
        warn 'Container app belum berjalan (deploy pertama?). Backup pra-deploy dilewati.'
    fi
fi

# ─────────────────────────────────────────────────────────────────
# 3. Build dan jalankan
# ─────────────────────────────────────────────────────────────────
step 'Menjalankan container'
if [ "$DO_BUILD" -eq 1 ]; then
    "${COMPOSE[@]}" up -d --build
else
    "${COMPOSE[@]}" up -d
fi

# Konfigurasi nginx di-bind-mount dari repo, dan `up -d` tidak menganggapnya
# perubahan, jadi container lama dibiarkan jalan.
#
# `nginx -s reload` saja TIDAK cukup dan pernah menyesatkan: git mengganti
# berkas alih-alih menulis di tempat, sehingga bind mount container lama masih
# menunjuk inode sebelum pull. Reload berhasil, melaporkan sukses, tapi yang
# dimuat adalah konfigurasi lama — perubahan tampak ter-deploy padahal tidak
# pernah aktif. Container harus dibuat ulang supaya mount menunjuk berkas baru.
"${COMPOSE[@]}" up -d --force-recreate webserver >/dev/null 2>&1     || fail 'Gagal membuat ulang container nginx.'

if "${COMPOSE[@]}" exec -T webserver nginx -t >/dev/null 2>&1; then
    ok 'Konfigurasi nginx dimuat ulang'
else
    "${COMPOSE[@]}" exec -T webserver nginx -t || true
    fail 'Konfigurasi nginx tidak valid. Situs sedang TIDAK dilayani.
         Perbaiki docker/nginx/default.conf lalu ulangi.'
fi

# ─────────────────────────────────────────────────────────────────
# 4. Tunggu sampai stabil
# ─────────────────────────────────────────────────────────────────
# Entrypoint menjalankan migrasi saat start; container butuh waktu sebelum
# statusnya bisa dipercaya. Restart loop baru terlihat setelah beberapa detik.
step 'Menunggu container stabil'
for _ in $(seq 1 30); do
    sleep 2
    restarting="$("${COMPOSE[@]}" ps --format '{{.Name}} {{.State}}' 2>/dev/null | grep -ci restarting || true)"
    [ "$restarting" -eq 0 ] && break
done

if [ "${restarting:-0}" -ne 0 ]; then
    "${COMPOSE[@]}" ps
    printf '\n'
    "${COMPOSE[@]}" logs --tail 40 app
    fail "Ada container yang restart loop. Log di atas menunjukkan sebabnya.
         Rollback: git reset --hard ${previous_commit} && ./deploy.sh --no-pull"
fi
ok 'Semua container berjalan'

# ─────────────────────────────────────────────────────────────────
# 5. Verifikasi — kerusakan harus ketahuan sekarang, bukan besok
# ─────────────────────────────────────────────────────────────────
step 'Verifikasi'

verify_failed=0

# Database dan Redis dari dalam container. Keduanya penyebab paling sering
# halaman 500, dan keduanya diam kalau .env tidak terbaca.
if "${COMPOSE[@]}" exec -T app php artisan tinker --execute='
    Illuminate\Support\Facades\Redis::connection()->ping();
    DB::connection()->getPdo();
' >/dev/null 2>&1; then
    ok 'Database dan Redis terhubung'
else
    warn 'Database atau Redis TIDAK terhubung'
    verify_failed=1
fi

# Migrasi tertunda menandakan entrypoint tidak sempat menyelesaikannya.
#
# `migrate --isolated` memakai atomic lock supaya app/worker/scheduler yang
# start bersamaan tidak saling menimpa. Kalau lock dari percobaan sebelumnya
# belum dilepas — misalnya container mati di tengah migrasi — perintahnya
# DILEWATI tanpa pesan apa pun dan tanpa exit code gagal. Container tetap
# sehat, situs tetap 200, dan satu-satunya jejaknya adalah baris Pending di
# sini. Karena itu nama berkasnya dicetak: menjalankan ulang migrasi tanpa
# tahu isinya bukan sesuatu yang boleh dilakukan otomatis di produksi.
#
# Dicocokkan ke kolom status di ujung baris, bukan ke seluruh baris. Ada
# migrasi bernama `add_unique_pending_per_period_to_revision_requests`; mencari
# kata "pending" di mana saja membuat migrasi yang sudah jalan terhitung
# tertunda selamanya.
#
# Diulang beberapa kali, bukan sekali. Entrypoint menjalankan migrasi saat
# container start dan prosesnya tidak berstatus "restarting", jadi pemeriksaan
# stabilitas di atas bisa lolos sementara migrasinya masih berjalan. Sekali
# periksa lalu dilaporkan tertunda hanya melatih orang mengabaikan peringatan.
pending_list=''
for _ in 1 2 3 4 5 6 7 8 9 10; do
    pending_list="$("${COMPOSE[@]}" exec -T app php artisan migrate:status 2>/dev/null         | grep -E 'Pending[[:space:]]*$' || true)"
    [ -z "$pending_list" ] && break
    sleep 5
done

pending="$(printf '%s' "$pending_list" | grep -c . || true)"

if [ "${pending:-0}" -eq 0 ]; then
    ok 'Tidak ada migrasi tertunda'
else
    warn "${pending} migrasi masih tertunda:"
    printf '%s
' "$pending_list" | sed 's/^/      /'
    warn 'Periksa isinya lebih dulu, lalu jalankan bila aman:'
    warn "  ${COMPOSE[*]} exec -T app php artisan migrate --force"
    verify_failed=1
fi

# Batas unggah ada di dua lapisan yang keduanya menolak berkas SEBELUM aplikasi
# melihatnya, tanpa menghasilkan pesan kesalahan di layar. Kalau salah satu
# tertinggal di nilai lama, unggahan dokumen Kamus berhenti diam-diam dan tidak
# ada yang bisa menghubungkannya dengan deploy ini.
php_upload="$("${COMPOSE[@]}" exec -T app php -r 'echo (int) ini_get("upload_max_filesize");' 2>/dev/null | tr -dc '0-9' || echo 0)"
if [ "${php_upload:-0}" -ge 12 ]; then
    ok "Batas unggah PHP ${php_upload}M"
else
    warn "Batas unggah PHP ${php_upload}M, seharusnya minimal 12M. Image belum di-build ulang."
    verify_failed=1
fi

if "${COMPOSE[@]}" exec -T webserver grep -qE 'client_max_body_size[[:space:]]+(1[2-9]|[2-9][0-9])M' /etc/nginx/conf.d/default.conf 2>/dev/null; then
    ok 'Batas unggah nginx memadai'
else
    warn 'Batas unggah nginx masih di bawah 12M. Unggahan Kamus akan ditolak tanpa pesan.'
    verify_failed=1
fi

# PDF dari Word/Canva hanya bisa diterima setelah ditulis ulang Ghostscript
# (PdfNormalizer). Tanpa gs, unggahan cover kembali ditolak sebagai "PDF yang
# tidak dapat dibuka" padahal berkasnya utuh.
if "${COMPOSE[@]}" exec -T app gs --version >/dev/null 2>&1; then
    ok 'Ghostscript tersedia untuk unggahan Kamus'
else
    warn 'Ghostscript tidak ada di container. Cover/pengesahan dari Word atau Canva akan ditolak.'
    verify_failed=1
fi

http_port="$(grep -E '^HTTP_PORT=' .env | cut -d= -f2- | tr -d '\r' || true)"
http_port="${http_port:-8014}"

# Dicoba beberapa kali, bukan sekali.
#
# nginx TIDAK ikut di-recreate saat hanya kode PHP yang berubah, sehingga
# koneksi upstream-nya masih menunjuk proses php-fpm lama selama beberapa detik
# setelah container app diganti. Request pertama ke sana membalas 502 walau
# aplikasinya sehat. Sekali gagal lalu dilaporkan sebagai peringatan hanya
# melatih orang mengabaikan peringatan.
#
# Yang diminta adalah `?lokal=1`, bukan `/login`. Dengan SSO karyawan aktif,
# `/login` memang membalas 302 ke portal SDM — itu perilaku yang benar, bukan
# kerusakan. Yang perlu dipastikan hidup adalah jalan masuk cadangan: kalau
# form username + password ikut mati, tidak ada seorang pun bisa masuk saat
# portal SDM sedang tidak bisa dihubungi.
code=000
for attempt in 1 2 3 4 5 6; do
    code="$(curl -sS -o /dev/null -m 30 -w '%{http_code}' "http://127.0.0.1:${http_port}/login?lokal=1" 2>/dev/null || echo 000)"
    [ "$code" = '200' ] && break
    [ "$attempt" -lt 6 ] && sleep 3
done

if [ "$code" = '200' ]; then
    ok "Halaman login cadangan menjawab HTTP 200 (port ${http_port})"
else
    warn "Halaman login cadangan menjawab HTTP ${code} setelah 6 percobaan"
    if [ "$code" = '502' ]; then
        warn 'nginx tidak dapat menghubungi php-fpm. Coba: '"${COMPOSE[*]}"' restart webserver'
    fi
    verify_failed=1
fi

# Perangkat WhatsApp tidak menghalangi deploy, tapi kalau terputus pesan hanya
# ditahan di antrean tanpa ada yang menyadarinya.
wa="$("${COMPOSE[@]}" exec -T app php artisan tinker --execute='
    echo app(App\Services\Wa\WaHealthService::class)->isDeviceAlive() ? "OK" : "MATI";
' 2>/dev/null | tail -1 | tr -d '\r' || true)"
case "$wa" in
    *OK*)   ok 'Perangkat WhatsApp terhubung' ;;
    *MATI*) warn 'Perangkat WhatsApp terputus — pesan akan ditahan, bukan terkirim' ;;
    *)      warn 'Status WhatsApp tidak dapat dibaca' ;;
esac

# SSO karyawan sengaja tidak menghalangi deploy: login username + password
# tetap jalan tanpanya. Tapi kalau key atau izin directory salah, satu-satunya
# gejalanya adalah tombolnya hilang dari halaman login. Tidak ada error di mana
# pun, dan tidak ada yang menghubungkannya dengan deploy ini.
sso="$("${COMPOSE[@]}" exec -T app php artisan tinker --execute='
    $s = app(App\Services\SdmDirectory::class);
    if (! $s->isEnabled()) { echo "MATI"; return; }
    try { $s->search("bu"); echo "OK"; } catch (\Throwable $e) { echo "GAGAL ", $e->getMessage(); }
' 2>/dev/null | tail -1 | tr -d '\r' || true)"
case "$sso" in
    *OK*)    ok 'SSO karyawan terhubung ke Sistem SDM' ;;
    *MATI*)  warn 'SSO karyawan tidak aktif (SDM_API_URL atau SDM_API_CLIENT_KEY kosong)' ;;
    *GAGAL*) warn "SSO karyawan tidak dapat menghubungi SDM: ${sso#*GAGAL }"
             warn '  Periksa SDM_API_CLIENT_KEY dan izin "directory" entri "simutu" di portal SDM.' ;;
    *)       warn 'Status SSO karyawan tidak dapat dibaca' ;;
esac

# ─────────────────────────────────────────────────────────────────
# 6. Ringkasan
# ─────────────────────────────────────────────────────────────────
printf '\n'
if [ "$verify_failed" -eq 0 ]; then
    printf '%s  Deploy selesai — %s%s\n\n' "$G" "$(git rev-parse --short HEAD)" "$N"
else
    printf '%s  Deploy selesai dengan peringatan.%s\n' "$Y" "$N"
    printf '  Periksa: %s logs --tail 60 app\n' "docker compose -f docker-compose.yml -f docker-compose.staging.yml"
    printf '  Rollback: git reset --hard %s && ./deploy.sh --no-pull\n\n' "$previous_commit"
    exit 1
fi
