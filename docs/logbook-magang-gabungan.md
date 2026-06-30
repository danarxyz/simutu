# Logbook Magang — SIMUTU (Gabungan Minggu 1–8)
**Periode:** 11 Maret 2026 – 21 April 2026

---

## Minggu 1 (11 – 13 Maret 2026)

### 1. Rabu, 11 Maret 2026 — Pertemuan Tim & Pembimbing

**Keterangan:** Kantor

**Deskripsi Kegiatan:**
- Pertemuan dengan tim (Niko - backend, Diah - UI/UX) dan pembimbing untuk perencanaan awal sistem SIMUTU
- Pembahasan scope, fitur utama, dan pembagian peran tim
- Pembuatan wireframe dan prototype awal di Stitch

**Catatan:** Pekerjaan sudah tuntas. Scope sistem disepakati (satu RS, tidak multi-RS).

**Bukti Kegiatan:** Foto pertemuan tim dan pembimbing di kantor; screenshot prototype awal di Stitch (project ID: `6032931231599450812`)

---

### 2. Kamis, 12 Maret 2026 — Perancangan Sistem

**Keterangan:** WFH

**Deskripsi Kegiatan:**
- Finalisasi PRD v2.0, perancangan ERD v1.1, dan penetapan business rules sistem
- Pembuatan RBAC Permission Matrix, Design Guideline, dan dokumentasi operasional
- Pembagian tugas tim: Niko (ERD, Sequence Diagram, System Architecture) dan Diah (User Flow, Use Case Diagram, Wireframe Unit RS)

**Catatan:** Pekerjaan sudah tuntas. Beberapa business rules masih perlu dikonfirmasi ke client/pembimbing (validasi N > D, integrasi SSO kepegawaian).

**Bukti Kegiatan:** Screenshot file `docs/prd.md` (PRD v2.0); screenshot `docs/erd/schema.dbml` (ERD v1.1); screenshot `docs/rbac.md` (permission matrix); screenshot `docs/design-guideline.md`

---

### 3. Jumat, 13 Maret 2026 — Review & Penyempurnaan Sistem

**Keterangan:** WFH

**Deskripsi Kegiatan:**
- Full review sistem — ditemukan dan diselesaikan 34 gap di area data, keamanan, arsitektur, bisnis, operasional, dan UX
- Update PRD, ERD v1.1, System Architecture, dan Design Guideline (tambah 7 section baru)
- Identifikasi gap dokumen UI/UX yang masih perlu dibuat untuk role Unit RS dan Direktur

**Catatan:** Pekerjaan sudah tuntas. Beberapa business rules masih perlu konfirmasi ke client (N > D blocking, integrasi SSO).

**Bukti Kegiatan:** Screenshot hasil review sistem (daftar 34 gap); screenshot ERD v1.1 di `docs/erd/erd.md`; screenshot `docs/design-guideline.md` section 16–22 yang baru ditambahkan

---

## Minggu 2 (16 – 18 Maret 2026)

### 4. Senin, 16 Maret 2026 — Pengerjaan Tugas Tim & Pengembangan Prototype

**Keterangan:** WFH

**Deskripsi Kegiatan:**
- Membuat Use Case Diagram, User Flow 6 alur, dan wireframe 5 screen Unit RS (mobile-friendly)
- Penemuan business rule baru dari analisis file Excel: input data harian (N+D per tanggal); update ERD ke v1.2 (`daily_inputs`)
- Pengembangan prototype admin: rebuild `monitoring.html`, buat `monitoring-detail.html` (heatmap kalender), dan landing page; review sequence diagram Niko (5 poin revisi)

**Catatan:** Ada kendala. Tugas Diah belum dikumpulkan sehingga dikerjakan mandiri. Business rule input harian berdampak ke banyak dokumen yang sudah dibuat. Sequence diagram Niko perlu direvisi.

**Bukti Kegiatan:** Screenshot file Excel referensi `1. Kepatuhan Identifikasi Pasien.xls`; screenshot `prototype/monitoring-detail.html` (heatmap kalender); screenshot ERD v1.2 (`daily_inputs`)

---

### 5. Selasa, 17 Maret 2026 — Redesign Dashboard & Penyempurnaan Prototype

**Keterangan:** WFH

**Deskripsi Kegiatan:**
- Redesign `dashboard.html`: 4 stat cards, sparkline, trend chart 6 bulan, unit monitoring grid, ranking top 3 & bottom 3
- Tambah dua state dashboard: Onboarding Mode (5 step setup) dan Normal Mode dengan toggle demo
- Redesign header, rename & reorder sidebar, perbaikan tabel monitoring

**Catatan:** Pekerjaan sudah tuntas. Ada kendala: security hook sempat memblokir edit `innerHTML`, disiasati dengan pure DOM methods.

**Bukti Kegiatan:** Screenshot `prototype/dashboard.html` tampilan Normal Mode; screenshot tampilan Onboarding Mode; screenshot sidebar setelah rename & reorder

---

### 6. Rabu, 18 Maret 2026 — UX Research Admin & Penetapan ADR-001, ADR-002

**Keterangan:** WFH

**Deskripsi Kegiatan:**
- UX Research role Admin/Komite Mutu: journey map, pain points, rekomendasi Nielsen Heuristics
- Penetapan ADR-001: 9 keputusan desain Dashboard Admin (KPI cards, trend chart, formula capaian RS, ranking label, dll)
- Penetapan ADR-002: Queue vs Synchronous boundary (queue hanya untuk Export, WA, Scheduler)

**Catatan:** Pekerjaan sudah tuntas. ADR-001 memerlukan beberapa iterasi diskusi sebelum keputusan final.

**Bukti Kegiatan:** Screenshot `docs/design/ux-research-admin.md`; screenshot `docs/adr/001-dashboard-admin-design-decisions.md`; screenshot `docs/adr/002-queue-vs-synchronous-operations.md`

---

*Libur Idul Fitri & Cuti Bersama: 19 – 23 Maret 2026*

---

## Minggu 3 (24 – 27 Maret 2026)

### 7. Selasa, 24 Maret 2026 — ADR-003, ADR-004, Pematangan ERD & Design Guideline

**Keterangan:** WFH

**Deskripsi Kegiatan:**
- Penetapan ADR-003 (UX Principles: validasi blur-based, soft delete + undo toast, wizard recovery, laporan compact/expand, pemetaan matrix) dan ADR-004 (input harian dikonfirmasi final)
- Pematangan ERD ke v1.6: hapus kolom `result`, tambah `target_type` dan `open_reason`, dokumentasi cascade soft delete
- Update Design Guideline ke 40 section (section 33–40: pemetaan, iconography, spacing, error pages, microinteractions, accessibility)

**Catatan:** Pekerjaan sudah tuntas. ERD perlu di-export ulang ke PNG dari dbdiagram.io (dikerjakan mandiri oleh user).

**Bukti Kegiatan:** Screenshot `docs/adr/003-ux-principles-decisions.md`; screenshot `docs/adr/004-input-data-harian-vs-bulanan.md`; screenshot ERD v1.6 di dbdiagram.io

---

### 8. Rabu, 25 Maret 2026 — Dokumen Arsitektur, Deploy Prototype & Setup Repository

**Keterangan:** WFH

**Deskripsi Kegiatan:**
- Pembuatan dokumen arsitektur teknis: 9 sequence diagram Mermaid, system architecture (Docker, CI/CD), dan user flow 3 role
- Setup GitLab repository (branch `main` + `develop`) dan deploy prototype ke Netlify
- Buat `README.md` dan dokumentasi tech stack dengan Context7 library IDs

**Catatan:** Pekerjaan sudah tuntas. Prototype berhasil live di Netlify dan dapat diakses publik untuk demo pembimbing.

**Bukti Kegiatan:** Screenshot `docs/architecture/sequence-diagrams.md` (9 alur Mermaid); screenshot GitLab repository; screenshot prototype live di Netlify — https://prototype-dan-wireframe-indikatormutu.netlify.app/

---

### 9. Kamis, 26 Maret 2026 — Refactor Laporan Unit & Pembaruan Dokumen Arsitektur

**Keterangan:** WFH

**Deskripsi Kegiatan:**
- Refactor `prototype/laporan-unit.html`: redesign dari flat menjadi compact/expand per indikator (breakdown Jan–Des on-demand) sesuai ADR-003
- Audit dan pembaruan menyeluruh ADR-001 s.d. ADR-008, dokumen UX Unit RS, operasi, RBAC, dan tech stack
- Penetapan keputusan teknis awal: auth = Filament built-in (tanpa WorkOS), testing framework = Pest

**Catatan:** Pekerjaan sudah tuntas. Sinkronisasi lintas dokumen membutuhkan pengecekan konsistensi istilah dan alur secara teliti.

**Bukti Kegiatan:** Screenshot `prototype/laporan-unit.html` tampilan compact; screenshot setelah expand salah satu indikator; screenshot folder `docs/adr/` berisi ADR 001–008

---

### 10. Jumat, 27 Maret 2026 — Standarisasi Prototype Unit RS

**Keterangan:** WFH

**Deskripsi Kegiatan:**
- Import dan standarisasi 21 screen Unit RS ke `prototype/unit-rs/` (rename file, tambah `nav.js`, standarisasi mobile container dan komponen via `style.css`)
- Penyelesaian 2 screen Stitch yang belum ada: Detail Kamus Indikator dan Session Timeout Warning Modal
- Standarisasi font ke Inter, update design guideline, dan update `CLAUDE.md` dengan daftar lengkap 23 screen Unit RS

**Catatan:** Pekerjaan sudah tuntas. Ada kendala: hook keamanan sempat menolak `innerHTML` pada `nav.js`, diperbaiki dengan DOM methods yang aman.

**Bukti Kegiatan:** Screenshot folder `prototype/unit-rs/` berisi 21 file HTML; screenshot salah satu halaman Unit RS di browser (mobile container); screenshot Stitch project Unit RS — https://stitch.withgoogle.com/projects/4705229548015112062

---

## Minggu 4 (30 – 31 Maret 2026)

### 11. Senin, 30 Maret 2026 — Implementasi Prototype Unit RS

**Keterangan:** WFH

**Deskripsi Kegiatan:**
- Implementasi dan penyempurnaan multi-halaman Unit RS (dashboard 4 varian state, form input harian, backfill, histori, laporan, auth flow)
- Wiring navigasi antar halaman: audit elemen interaktif, penyusunan mapping trigger, rewrite `nav.js`
- Evaluasi ilustrasi SVG pada halaman login; diputuskan di-rollback agar login tetap minimal dan fokus

**Catatan:** Ada kendala. Progres wiring sempat tertunda oleh interupsi hook sesi, eksekusi final dilanjutkan ke sesi berikutnya.

**Bukti Kegiatan:** Screenshot `prototype/unit-rs/dashboard.html` (4 varian state); screenshot `prototype/unit-rs/form-input-harian.html`; screenshot mapping navigasi Unit RS

---

### 12. Selasa, 31 Maret 2026 — Standarisasi Prototype Admin & Kontrol Periode

**Keterangan:** WFH

**Deskripsi Kegiatan:**
- Batch standarisasi UI Admin via script Python (design system, font, sidebar, header, scrolling) dan penambahan halaman `kontrol-periode.html` + `pengaturan.html`
- Implementasi 3 feedback pembimbing: PC compatibility, locked experience (WA ke admin), kalender sebagai main input; update PRD (grace period dinamis)
- Refactor `kontrol-periode.html` (modal centered), cleanup monitoring, perbaikan konsistensi metrik dan sidebar; commit ke branch `develop`

**Catatan:** Pekerjaan sebagian tuntas. Alignment design system terhenti karena limit usage agent, perlu dilanjutkan di sesi berikutnya.

**Bukti Kegiatan:** Screenshot `prototype/admin/kontrol-periode.html` (halaman baru); screenshot `prototype/unit-rs/form-edit-harian.html`; screenshot commit GitLab branch `develop` (commit `7826cea`)

---

## Minggu 5 (1 – 2 April 2026)

### 13. Rabu, 1 April 2026 — Persiapan Materi Review untuk Pembimbing

**Keterangan:** WFH

**Deskripsi Kegiatan:**
- Menyusun checklist fitur dan alur kritis prototype untuk didiskusikan pembimbing ke pihak RS
- Finalisasi wiring navigasi Unit RS: melengkapi tombol yang masih `href="#"` di halaman dashboard dan form
- Verifikasi seluruh alur prototype berjalan end-to-end; menyerahkan link Netlify ke pembimbing

**Catatan:** Pekerjaan sudah tuntas. Checklist dan link prototype diserahkan ke pembimbing untuk digunakan saat diskusi dengan pihak RS.

**Bukti Kegiatan:** Screenshot dokumen checklist fitur prototype; screenshot chat grup WhatsApp pengiriman link prototype Netlify ke pembimbing; screenshot `prototype/unit-rs/nav.js` setelah wiring dilengkapi

---

### 14. Kamis, 2 April 2026 — Review & Studi Tech Stack

**Keterangan:** WFH

**Deskripsi Kegiatan:**
- Mempelajari dokumentasi Filament v5: konsep panel, resource, widget, dan auth guard
- Mempelajari Livewire v4: lifecycle hooks, reaktivitas komponen, dan integrasi dengan Alpine.js
- Menunggu feedback review pembimbing terkait prototype yang telah dikirim sebelumnya

**Catatan:** Kegiatan fokus pada pemahaman mendalam tech stack sebelum mulai implementasi. Feedback dari pembimbing belum diterima pada hari ini.

**Bukti Kegiatan:** Catatan belajar / ringkasan dokumentasi Filament dan Livewire

---

## Minggu 6 (6 – 7 April 2026)

### 15. Senin, 6 April 2026 — Menerima Feedback Pembimbing

**Keterangan:** WFH

**Deskripsi Kegiatan:**
- Menerima feedback pembimbing via WhatsApp (hasil diskusi dengan pihak RS): 4 poin revisi mencakup mandatory input, figura capaian, fitur unduh laporan, dan penambahan fitur PDSA
- Mendokumentasikan seluruh poin revisi untuk ditindaklanjuti

**Catatan:** Feedback diterima dan terdokumentasi. Poin revisi akan dibahas bersama tim magang keesokan harinya.

**Bukti Kegiatan:** Screenshot pesan WhatsApp dari pembimbing (data pribadi disensor)

---

### 16. Selasa, 7 April 2026 — Diskusi Tim: Tindak Lanjut Feedback Pembimbing

**Keterangan:** WFH

**Deskripsi Kegiatan:**
- Diskusi bersama tim magang membahas 4 poin feedback pembimbing yang diterima sehari sebelumnya
- Menyepakati cara implementasi revisi ke dalam prototype dan sistem: pembagian tugas, prioritas, dan pendekatan teknis untuk masing-masing poin

**Catatan:** Diskusi selesai, rencana implementasi disepakati bersama tim.

**Bukti Kegiatan:** Catatan hasil diskusi / screenshot chat grup tim magang

---

## Minggu 7 (9 April 2026)

### 17. Kamis, 9 April 2026 — Implementasi ADR-011 ke Prototype & Spec PDSA Navigation

**Keterangan:** WFH

**Deskripsi Kegiatan:**
- Implementasi state "Tidak Ada Pasien" (N=0, D=0) ke prototype sesuai ADR-011: kalender histori Unit RS (simbol dash + legend swatch) dan tabel monitoring Admin
- Menyusun spec navigasi PDSA multi-indikator: alur dashboard → `pdsa-list.html` → `pdsa-form.html` dengan konteks "Indikator X dari Y"

**Catatan:** Pekerjaan sudah tuntas. Seluruh 4 commit hari ini berhasil masuk ke branch `develop`.

**Bukti Kegiatan:** Screenshot `prototype/unit-rs/histori-kalender.html` (sel "Tidak Ada Pasien" dengan simbol dash + legend); screenshot `prototype/admin/monitoring.html` (kolom status "Tidak Ada Pasien"); file spec `docs/superpowers/specs/2026-04-09-pdsa-navigation-design.md`

---

### 18. Jumat, 10 April 2026 — Redesain Monitoring Admin & Improvisasi UI PDSA Unit RS

**Keterangan:** WFH

**Deskripsi Kegiatan:**
- Menyusun rencana redesain halaman monitoring Admin dan mengimplementasikan KPI cards actionable sebagai pengganti stats row, disertai perbaikan row selection dan floating action bar
- Menambahkan sticky filter bar global dan row checkboxes pada monitoring Admin untuk mendukung bulk action lintas unit
- Improvisasi UI PDSA Unit RS: Wizard Stepper 4 langkah (Plan→Do→Study→Act), helper text, navigasi Tab pada list, dan fitur simpan draft

**Catatan:** Pekerjaan sudah tuntas. 6 commit masuk ke branch `develop`.

**Bukti Kegiatan:** Screenshot `prototype/admin/monitoring.html` (KPI cards + filter bar); screenshot `prototype/unit-rs/pdsa-form.html` (wizard stepper); screenshot `prototype/unit-rs/pdsa-list.html` (tab navigasi)

---

## Minggu 8 (13 – 17 April 2026)

<!-- (Tanggal 13 April 2026 diisi oleh user) -->

### 22. Kamis, 16 April 2026 — Restrukturisasi PRD & Transisi ke Ruang Kerja Unit RS

**Keterangan:** WFH

**Deskripsi Kegiatan:**
- Restrukturisasi PRD Laporan Rumah Sakit menjadi *indicator-centric* dengan dukungan *dynamic charts* (ref: commit `08f3b2c`)
- Cleanup masif repositori: Penghapusan file dokumentasi lama (`docs/`) dan sinkronisasi struktur codebase terbaru
- Transisi konsep Dashboard Unit RS menjadi "Ruang Kerja": Perombakan struktur file (rename `dashboard.html` → `ruang-kerja.html`) dan pembaruan alur kerja user
- Implementasi halaman Tindak Lanjut PDSA Admin dan sinkronisasi wireframe input harian v2

**Catatan:** Pekerjaan sudah tuntas. Struktur repositori telah dibersihkan dan konsep Ruang Kerja siap untuk diuji coba.

**Bukti Kegiatan:** Screenshot `git log --oneline` (commit `08f3b2c`); screenshot folder prototype setelah transisi Ruang Kerja; status `git diff --stat` (cleanup docs)

---

### 23. Jumat, 17 April 2026 — Fase 1 Development

**Keterangan:** WFH

**Deskripsi Kegiatan:**
- Menjalankan Fase 1 (Skeleton) sesuai development process: finalisasi `docker-compose.yml` untuk service `app`, `webserver`, `db`, `redis`, `horizon`, `scheduler`, `mailpit`, dan `gotenberg` serta memastikan akses internal `http://gotenberg:3000`
- Instalasi package inti sesuai task Fase 1 menggunakan command Docker (`docker compose exec app composer require ...`) untuk `filament/filament`, `spatie/laravel-permission`, `spatie/laravel-activitylog`, `maatwebsite/excel`, `spatie/laravel-pdf`, `laravel/horizon`, dan `laravel/telescope`, lalu sinkronisasi dependensi proyek
- Setup environment awal: konfigurasi `.env` untuk PostgreSQL + Redis + queue, set `GOTENBERG_URL`, penyesuaian hashing `argon2id`, dan validasi konfigurasi dasar Laravel via container (`docker compose exec app php artisan ...`)

**Catatan:** Pekerjaan sudah tuntas. Fase 1 ditutup setelah checklist skeleton terpenuhi (compose, package, environment) sehingga siap lanjut ke Fase 2 (Database & Models).

**Bukti Kegiatan:** Screenshot hasil `docker compose config`; screenshot `docker compose exec app composer show` (package Fase 1); screenshot `docker compose exec app php artisan config:show database` (DB PostgreSQL aktif)

---

## Minggu 9 (20 – 21 April 2026)

### 20. Senin, 20 April 2026 — Fase 2 Development (Database & Models) — Migrations

**Keterangan:** WFH

**Deskripsi Kegiatan:**
- Menjalankan Fase 2 bagian migration sesuai development process: implementasi urutan tabel inti dari `users`, `units`, `unit_user`, `indicators`, `books`, hingga `book_indicators`
- Menambahkan constraint penting per tabel (unique composite, enum status, partial unique index `books_year_active_unique`, serta kolom JSON snapshot/draft sesuai ERD)
- Melakukan verifikasi bertahap via container dengan `docker compose exec app php artisan migrate --pretend` untuk memastikan setiap migration valid sebelum dijalankan penuh

**Catatan:** Pekerjaan sudah tuntas. Sub-fase migration awal Fase 2 selesai dan siap dilanjutkan ke migration lanjutan + model implementation.

**Bukti Kegiatan:** Screenshot file migration di `database/migrations`; screenshot hasil `docker compose exec app php artisan migrate --pretend` (tanpa error)

---

### 21. Selasa, 21 April 2026 — Fase 2 Development (Database & Models) — Models, Events, Seeder

**Keterangan:** WFH

**Deskripsi Kegiatan:**
- Menyelesaikan migration lanjutan Fase 2 (`indicator_unit_mappings`, `daily_inputs`, `submission_periods`, `pdsa_records`, `atl_records`, `settings`) beserta constraint validasi data
- Implementasi model Eloquent sesuai standar: `BookIndicator` sebagai `Pivot`, accessor `result` pada `DailyInput`, relasi `withTrashed()` (`enteredBy`, `openedBy`, `picUser`), dan penerapan `UnitScope` pada model yang ditentukan
- Menyiapkan `DailyInputObserver` + event `DailyInputChanged` + listener invalidasi cache laporan, lalu melengkapi seeder dasar (`SettingsSeeder`, `RolesAndPermissionsSeeder`, `AdminUserSeeder`)

**Catatan:** Pekerjaan sudah tuntas. Fase 2 (Database & Models) tersusun end-to-end dan siap dipakai sebagai fondasi Fase 3 (Auth & RBAC).

**Bukti Kegiatan:** Screenshot `docker compose exec app php artisan migrate:status` (semua migration `Ran`); screenshot `docker compose exec app php artisan event:list` (event terdaftar); screenshot `docker compose exec app php artisan db:seed` (sukses)
