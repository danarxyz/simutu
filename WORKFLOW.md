# 🗺️ SIMUTU — Developer Workflow Guide
**Untuk:** Danar (Lead Developer)
**Terakhir diperbarui:** 2026-04-16

Dokumen ini adalah peta harian lo. Dari buka laptop sampai push code, semua ada di sini.

---

## 🖥️ Environment Overview

Lo punya **3 environment**:

```
Local (laptop lo)
    ↓  push ke branch develop
Staging (auto deploy via GitLab CI)
    ↓  manual approval
Production (server RS Prima Medika)
```

| | Local | Staging | Production |
|--|-------|---------|------------|
| **Tujuan** | Coding & eksperimen | QA & demo pembimbing | Dipakai RS beneran |
| **Trigger** | Manual | Push ke `develop` | Merge `develop` → `main` + approval |
| **Debug** | `APP_DEBUG=true` | false | false |
| **Data** | Fake / seeder | Fake / seeder | Data RS nyata |
| **URL** | `localhost:8000` | `staging.simutu.xxx` | `simutu.rsprimamedika.com` |

---

## 📅 Workflow Harian

### Mulai kerja

```bash
# 1. Masuk folder project
cd C:\Users\danar\Documents\danar-project\simutu

# 2. Hidupkan Docker
docker compose up -d

# 3. Verifikasi semua container jalan
docker compose ps

# 4. Buka browser
# App: http://localhost:8000
# Horizon: http://localhost:8000/horizon
# Mailpit: http://localhost:8025
```

### Mulai task baru

```bash
# 1. Pastikan branch develop sudah terbaru
git checkout develop
git pull origin develop

# 2. Buat branch baru dari develop
git checkout -b feature/nama-fitur

# Contoh:
git checkout -b feature/migration-users
git checkout -b feature/laporan-service
git checkout -b feature/dashboard-admin
```

### Coding dengan Claude Code

```bash
# Buka Claude Code dari folder simutu
claude

# Kasih task spesifik:
# "Kerjakan Task 2.1 dari AGENTS.md. Baca CLAUDE.md dulu."
```

### Selesai coding, siap commit

```bash
# 1. Cek apa yang berubah
git status
git diff

# 2. Test dulu sebelum commit
docker compose exec app php artisan test

# 3. Kalau test pass, commit
git add .
git commit -m "feat: create users migration with auth_provider column"

# Format commit message:
# feat: fitur baru
# fix: bug fix
# refactor: refactor tanpa perubahan behavior
# docs: update dokumentasi
# test: tambah/update test
```

### Push dan buat Merge Request

```bash
# Push branch ke GitLab
git push origin feature/nama-fitur

# Buka GitLab → buat Merge Request ke branch develop
# GitLab CI akan otomatis run tests
# Kalau CI pass → merge
```

---

## 🌿 Git Branch Strategy

```
main          ← production. JANGAN commit langsung ke sini.
  │
develop       ← staging. Semua fitur selesai di-merge ke sini.
  │
  ├── feature/migration-users
  ├── feature/laporan-service
  ├── feature/dashboard-admin
  └── fix/n-d-validation
```

**Aturan:**
- **Satu task = satu branch** (sesuai task di AGENTS.md)
- **Jangan commit langsung ke `develop` atau `main`**
- **Branch dibuat dari `develop`**, bukan dari `main`
- **Merge Request harus CI pass** sebelum di-merge

---

## 🔄 CI/CD Pipeline

### Apa yang terjadi saat push ke `feature/*`
```
Push → GitLab CI:
  1. Install dependencies (composer install)
  2. Run php artisan test
  3. Laporan: pass/fail
```

### Apa yang terjadi saat merge ke `develop`
```
Merge ke develop → GitLab CI:
  1. Install dependencies
  2. Run tests
  3. Build Docker image
  4. Deploy otomatis ke staging
  5. Run php artisan migrate di staging
```

### Apa yang terjadi saat merge ke `main`
```
Merge ke main → GitLab CI:
  1. Install dependencies
  2. Run tests
  3. Build Docker image
  4. ⏸️  BERHENTI — tunggu manual approval
  5. (setelah approved) Deploy ke production
  6. Run php artisan migrate --force di production
```

**Manual approval** ada di GitLab → Pipeline → klik "Deploy to Production" → klik Play.

---

## 🛠️ Perintah Docker yang Sering Dipakai

```bash
# Hidupkan semua service
docker compose up -d

# Matikan semua service
docker compose down

# Restart satu service (misal setelah ganti config)
docker compose restart app

# Lihat log realtime
docker compose logs -f app
docker compose logs -f horizon

# Masuk ke container app (untuk jalankan artisan)
docker compose exec app bash

# Jalankan artisan command
docker compose exec app php artisan migrate
docker compose exec app php artisan db:seed
docker compose exec app php artisan test
docker compose exec app php artisan horizon:status
docker compose exec app php artisan queue:failed

# Clear semua cache
docker compose exec app php artisan optimize:clear
```

---

## 📋 Checklist Sebelum Merge ke Develop

Setiap sebelum Merge Request ke `develop`:

- [ ] `php artisan test` pass semua
- [ ] `php artisan migrate --pretend` tidak error (kalau ada migration baru)
- [ ] Tidak ada `dd()`, `dump()`, atau `var_dump()` tertinggal di kode
- [ ] `APP_DEBUG=true` sudah diset (jangan commit `false` untuk local)
- [ ] CLAUDE.md sudah diupdate kalau ada model/fitur baru
- [ ] Tidak ada credentials atau API key yang ter-commit

---

## 📋 Checklist Sebelum Merge ke Main (Production)

- [ ] Sudah demo di staging ke pembimbing → approved
- [ ] Semua bug dari staging sudah di-fix
- [ ] `php artisan test` di staging pass
- [ ] Backup production sudah dijalankan manual
- [ ] `.env` production sudah diupdate kalau ada variable baru
- [ ] Migration sudah di-test di staging
- [ ] Catat versi di changelog

---

## 🚨 Kalau Ada Error di Production

**Jangan panik. Ikuti urutan ini:**

```
1. Cek log dulu
   docker compose exec app tail -f storage/logs/laravel-$(date +%Y-%m-%d).log

2. Cek apakah container masih jalan
   docker compose ps

3. Cek queue masih jalan
   docker compose exec app php artisan horizon:status

4. Kalau error di migration atau kode baru → rollback
   docker compose exec app php artisan migrate:rollback
   git revert [commit-hash]
   git push origin main

5. Kalau tidak bisa di-rollback → hubungi pembimbing
```

---

## 📁 Struktur Folder yang Perlu Lo Tahu

```
simutu/
├── app/
│   ├── Filament/          ← Resource, Page, Widget, Auth
│   ├── Models/            ← Eloquent models
│   ├── Services/          ← LaporanService, dll
│   ├── Observers/         ← DailyInputObserver, dll
│   ├── Events/            ← DailyInputChanged, dll
│   ├── Listeners/         ← InvalidateLaporanCacheListener, dll
│   └── Jobs/              ← ExportLaporanPdfJob, dll
├── database/
│   ├── migrations/        ← Satu file per tabel
│   └── seeders/           ← SettingsSeeder, RolesSeeder, dll
├── docs/                  ← Semua dokumentasi project
├── resources/views/       ← Blade templates (PDF, dll)
├── tests/
│   ├── Unit/              ← Test formula LaporanService
│   └── Feature/           ← Test alur per role
├── AGENTS.md              ← Task list untuk Claude Code
├── AI_AGENTS.md           ← Engineering rules
├── CLAUDE.md              ← Context untuk Claude Code (dibaca otomatis)
├── DEVELOPMENT_ROADMAP.md ← Urutan pengerjaan
└── docker-compose.yml     ← Local development
```

---

## 🆘 Quick Reference — Kalau Lupa

| Pertanyaan | Jawaban |
|------------|---------|
| Mau mulai task baru, dari mana? | Buka `AGENTS.md`, cari task berikutnya |
| Mau tahu business rule X, di mana? | `docs/prd.md` |
| Mau tahu keputusan arsitektur Y, di mana? | `docs/adr/` |
| Mau tahu schema tabel Z, di mana? | `docs/erd/schema.dbml` |
| Mau tahu permission role, di mana? | `docs/ops/rbac.md` |
| Claude Code butuh context, kasih apa? | Selalu mulai dengan "Baca CLAUDE.md" |
| Ada error, pertama cek apa? | Log: `docker compose logs -f app` |
| Mau deploy staging, gimana? | Push ke `develop`, CI otomatis handle |
| Mau deploy production, gimana? | Merge `develop` → `main`, approve di GitLab |
