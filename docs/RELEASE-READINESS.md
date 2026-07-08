# SIMUTU — Laporan Kesiapan Rilis (Go-Live Readiness)

> Disusun sebagai sign-off akhir proyek sebelum rilis `develop` → `main`.
> Tanggal: 2026-06-29 | Branch dinilai: `develop` | Penilai: Tim Engineering

## 1. Ringkasan Eksekutif

SIMUTU secara fungsional sudah matang dan layak masuk tahap rilis. Cakupan
fitur lengkap (multi-panel RBAC, input harian, laporan, export PDF/Excel,
notifikasi WhatsApp, audit log, kamus mutu) dengan **665 tes otomatis lulus
(0 gagal)**. Disiplin arsitektur tinggi: 21 ADR terdokumentasi, SSOT kalkulasi
di `LaporanService`, cache invalidation terpusat, dan operasional terjadwal.

Status keseluruhan: **SIAP RILIS DENGAN CATATAN.** Tidak ada cacat logika
yang menghalangi; pekerjaan tersisa berada di ranah kebersihan rilis,
hardening produksi, dan verifikasi operasional.

## 2. Bukti Kualitas (yang bisa dibanggakan)

| Aspek | Bukti |
|-------|-------|
| Tes otomatis | 665 lulus, 1482 assertion, 0 gagal |
| Arsitektur | ADR-001 s/d ADR-021 terdokumentasi |
| Kalkulasi | SSOT tunggal di `LaporanService` (ADR-008) |
| Keamanan auth | Argon2id, rate limit login, session 2 jam, audit log |
| Operasional | 13 tugas terjadwal (lock, ATL/PDSA, WA, backup, cleanup) |
| Kebersihan kode | Pint pass, standar Spatie Laravel |

## 3. Checklist Go-Live

Legenda: ✅ selesai · ⚠️ perlu aksi/verifikasi sebelum go-live · ❌ blocker

### 3.1 Sistem & Rilis
- ✅ Working tree reproducible dari git (untracked dibersihkan, debug test dihapus)
- ✅ Test suite hijau (665/665)
- ⚠️ `main` tertinggal 310 commit di belakang `develop` — rilis WAJIB lewat
  release PR + tag versi (`v1.0.0`), bukan merge senyap
- ⚠️ Susun CHANGELOG ringkas untuk rilis (fitur utama yang dibawa ke main)

### 3.2 Keamanan
- ✅ Tidak ada secret ter-commit (`.env.example` bersih, token Fonnte via settings)
- ⚠️ Pastikan di server prod: `APP_DEBUG=false`, `APP_ENV=production`,
  `SESSION_SECURE_COOKIE=true`, `APP_URL` https (default `.env.example` masih local)
- ⚠️ Tutup atau risk-accept tertulis temuan pentest
  (`docs/security/auth_security_audit_report.md`) sebelum data pasien nyata masuk
- ⚠️ Verifikasi security headers & paksa HTTPS di Nginx

### 3.3 Data & Backup
- ✅ `spatie/laravel-backup` terpasang & terjadwal (`backup:run` 02:45, `backup:clean` 02:30)
- ✅ Kegagalan backup tercatat ke `laravel.log` (`MAIL_MAILER=log`, tanpa dependensi email)
- ⚠️ **Backup hanya ke disk `local` (RISIKO DITERIMA).** Offsite cloud (R2/S3)
  tidak tersedia. Mitigasi wajib: salin file backup keluar VPS secara berkala
  (mis. ke volume/disk terpisah atau unduh manual), agar tidak hilang bersama server
- ⚠️ Uji **restore** backup minimal sekali (backup tak teruji = tak ada backup)

### 3.4 Operasional & Observability
- ✅ Scheduler lengkap & Horizon snapshot tiap 5 menit
- ⚠️ Pastikan Horizon, scheduler, queue worker auto-restart di prod (supervisor/docker restart policy)
- ⚠️ Health check endpoint + monitoring uptime
- ⚠️ Runbook deploy + rollback terverifikasi (`docs/ops/operations.md`)

### 3.5 UI / UX
- ✅ Pola loading skeleton, dirty-state guard, toast transparan sudah diterapkan
- ✅ Aturan copy non-teknis (tanpa em dash) ditegakkan
- ⚠️ Tindak lanjuti temuan `docs/ux-audit/AUDIT-UX-SIMUTU.md`
- ⚠️ Verifikasi empty/error state & flow mobile operator end-to-end

### 3.6 Logika Bisnis (smoke test manual di staging)
- ⚠️ Grace period 5 hari + auto-lock 00:05
- ⚠️ Blokir N>D di 3 layer
- ⚠️ Kalkulasi capaian bulanan `SUM(N)/SUM(D)` dengan N=0,D=0 dikecualikan
- ⚠️ Flow export → tanda tangan sekuensial
- ✅ Onboarding unit baru (ADR-022): aktivasi unit terblok tanpa indikator; setelah
  mapping, periode input langsung tersedia (event-based, bukan menunggu job harian);
  Input Harian membedakan pesan "belum dikonfigurasi" vs "terkunci sah"

### 3.7 Handover / Dokumentasi
- ✅ ADR 001-022, PRD, ERD, RBAC matrix tersedia
- ⚠️ README "cara menjalankan" untuk reviewer/penilai magang
- ⚠️ Ringkasan kontribusi + bukti (jumlah tes, fitur) untuk laporan

## 4. Daftar Blocker Sebelum `main`

1. ⚠️ Konfirmasi env produksi hardened (`APP_DEBUG=false`, HTTPS, secure cookie)
2. ⚠️ Triase/penutupan temuan pentest
3. ⚠️ Release PR + tag versi + CHANGELOG
4. ⚠️ Uji restore backup + atur penyalinan backup keluar VPS (offsite cloud tidak tersedia, risiko diterima)

## 5. Rekomendasi Urutan Eksekusi

1. Selesaikan blocker bagian 4
2. Smoke test manual bisnis-logic di staging (3.6)
3. Tindak lanjut UX audit (3.5)
4. Buat release PR `develop` → `main`, tag `v1.0.0`
