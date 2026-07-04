# Sumber Analisis Aktivitas Pengembang — SIMUTU
Dokumen ini merangkum berbagai sumber data di dalam proyek **SIMUTU** yang dapat digunakan oleh pengembang atau institusi (misalnya untuk kebutuhan laporan magang, portofolio, atau logbook) untuk membuktikan kontribusi dan melacak setiap perubahan yang telah dilakukan.

---

## 1. Git Commits (`git log`)
* **Kegunaan:** Rekaman riwayat pekerjaan yang sifatnya selesai secara logis dan telah digabungkan ke repositori.
* **Cara Mengakses:**
  ```bash
  # Melihat daftar commit dari tanggal 1 Mei hingga 30 Juni 2026
  git log --since="2026-05-01" --until="2026-06-30" --pretty=format:"%h - %an, %ad : %s" --date=short
  ```
* **Kelebihan:** Sangat terstruktur, memiliki identitas pembuat (author), hash commit unik, pesan commit yang deskriptif, dan timestamp yang akurat.

---

## 2. Git Reflog (`git reflog`)
* **Kegunaan:** Melacak setiap perubahan lokal pada referensi `HEAD` Git. Berbeda dengan `git log`, `reflog` mencatat langkah-langkah yang dibatalkan, proses checkout antar-cabang (branch), stashing, reset, atau commit yang sempat dihapus.
* **Cara Mengakses:**
  ```bash
  git reflog --date=local | grep -E "May|Jun"
  ```
* **Kelebihan:** Sangat baik untuk merekam proses trial-and-error pengembang harian yang tidak masuk ke commit utama.

---

## 3. Database Migrations (`database/migrations/`)
* **Kegunaan:** Rencana skema database yang dibuat secara berurutan berdasarkan waktu. Setiap file migrasi diawali dengan timestamp pembuatan (Format: `YYYY_MM_DD_HHMMSS`).
* **Kelebihan:** Menyediakan bukti konkret mengenai perubahan arsitektur data (misalnya: pembuatan kolom tanda tangan digital, konvalidasi data harian `N <= D`, dan pengaturan tabel notifikasi WhatsApp).

---

## 4. Spatie Activity Log (`activity_log` table)
* **Kegunaan:** Proyek SIMUTU dilengkapi dengan Spatie Laravel Activitylog yang merekam aktivitas interaksi pengguna dengan aplikasi.
* **Cara Mengakses (melalui database atau Tinker):**
  ```bash
  # Menghitung total aktivitas selama Mei - Juni 2026
  docker compose exec app php artisan tinker --execute "echo DB::table('activity_log')->whereBetween('created_at', ['2026-05-01', '2026-06-30 23:59:59'])->count() . PHP_EOL;"
  ```
* **Kelebihan:** Merekam pengujian manual yang dilakukan oleh pengembang (misalnya log masuk/keluar, input data capaian harian, cetak PDF, atau perubahan aturan grace period). Selama Mei – Juni 2026, tercatat sebanyak **5.427 log aktivitas** yang valid.

---

## 5. Konfigurasi Kontainer & Environment (`docker-compose.yml`, `.env.example`)
* **Kegunaan:** Menunjukkan kontribusi di tingkat operasional (Ops) dan deployment.
* **Kelebihan:** Perubahan seperti pemisahan supervisor Laravel Horizon untuk antrean notifikasi WA, upgrade database Redis ke versi 8, dan otomatisasi auto-migrate saat container dijalankan membuktikan pengerjaan di level DevOps.

---

## 6. Transkrip AI Assistant (Agent Transcripts)
* **Kegunaan:** Catatan dialog antara pengembang dan AI Coding Assistant (seperti Google Antigravity, Claude Code, atau Cursor).
* **Cara Mengakses:** Berkas transkrip tersimpan di sistem lokal, misalnya di direktori:
  `~/.gemini/antigravity-cli/brain/cf86fc6f-15fa-4bab-a952-4e32af8d1f48/`
* **Kelebihan:** Menyediakan konteks naratif yang sangat detail mengenai *mengapa* suatu solusi dipilih, kode apa saja yang diedit secara real-time, dan log pengujian unit yang dijalankan.

---

## 7. Catatan Implementasi `CLAUDE.md` & `DEVELOPMENT_ROADMAP.md`
* **Kegunaan:** Berkas markdown di root proyek yang bertindak sebagai dokumentasi ringkasan rilis fitur.
* **Kelebihan:** Menyediakan dokumentasi tingkat tinggi (high-level) yang mudah dibaca oleh non-programmer untuk melihat progres berkala proyek.
