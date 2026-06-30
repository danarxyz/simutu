# ADR-002 — Queue vs Synchronous Operations
**Tanggal:** 2026-03-13
**Status:** Accepted

---

## Konteks

Sistem menggunakan Laravel Horizon + Redis sebagai queue driver. Perlu keputusan eksplisit operasi mana yang harus dijalankan via background queue dan mana yang harus synchronous langsung ke DB — karena salah penerapan berdampak langsung ke UX.

## Keputusan

### Operasi via Queue (Background Job)

| Operasi | Role | Queue | Alasan |
|---------|------|-------|--------|
| Export Excel laporan | Admin, Direktur | `low` | Volume data besar (lintas semua unit × semua indikator × 31 hari), jangan block UI |
| Export PDF laporan | Admin, Direktur, Unit RS | `low` | Render via Gotenberg headless Chromium (~1–3 detik), terlalu lambat untuk synchronous (ADR-016) |
| Kirim WA manual via Fonnte | Admin | `high` | External API call, bisa timeout |
| Kirim WA otomatis H+5 | — (scheduler) | `default` | Triggered scheduler, pure background |
| Auto-lock `submission_periods` | — (scheduler) | scheduler | Tidak ada user interaction |
| Auto-create `submission_periods` awal bulan | — (scheduler) | scheduler | Tidak ada user interaction |
| Audit log write | — | `low` | Non-blocking, low priority |
| Auto-save draft wizard kamus | Admin | `low` | Debounced, low priority |

### Operasi Synchronous (Langsung ke DB / Response Langsung)

| Operasi | Role | Alasan |
|---------|------|--------|
| Semua CRUD: unit, user, indikator, pemetaan, buku | Admin | User butuh konfirmasi sukses/error langsung |
| Input data harian (daily_inputs) | Unit RS | User harus tahu valid/invalid saat itu juga |
| Lock / unlock submission_periods manual | Admin | Admin butuh feedback langsung |
| Login, logout, reset password | Semua | Harus synchronous |
| Semua read / query untuk tampilan | Semua | Tidak ada alasan di-queue |
| Validasi form (N > D, tanggal, dll) | Semua | Harus realtime saat submit |
| Export Excel laporan | Unit RS | Volume data kecil (1 unit × maks 10 indikator × 31 hari) — selesai dalam milidetik, queue tidak justified |
| Unduh PDF Figura Mutu | Admin, Unit RS | Tabel sederhana, generate sangat cepat, return file langsung |

### Operasi Browser-Side (Tidak Ada Backend)

| Operasi | Mekanisme | Alasan |
|---------|-----------|--------|
| Cetak Laporan (Laporan Unit / Laporan RS) | CSS `@media print` + `window.print()` | Data sudah ada di halaman, tidak perlu regenerate server-side |
| Cetak Figura Mutu | CSS `@media print` + `window.print()` | Konten sudah di-render di browser, cetak langsung |

## Alasan

Menggunakan queue untuk operasi CRUD biasa akan menyebabkan user submit form tanpa tahu hasilnya sampai job diproses — ini melanggar prinsip **Visibility of System Status** (Nielsen Heuristic #1). User butuh feedback synchronous untuk semua operasi yang mereka trigger secara eksplisit.

Queue hanya digunakan ketika:
1. Operasi terlalu lambat untuk ditunggu (export berat)
2. Melibatkan external API yang bisa timeout (Fonnte)
3. Dipicu oleh scheduler tanpa interaksi user (auto-lock, auto-create)
4. Operasi non-kritis yang bisa diproses belakangan (audit log)

## Konsekuensi

- Export Excel (Admin/Direktur): UI menampilkan loading state → bell notification + download saat job selesai (via queue)
- Export Excel (Unit RS): response langsung dengan file download — tidak ada queue, tidak ada bell
- Export PDF (semua role): UI menampilkan loading state → bell notification + download saat job selesai (via queue)
- Cetak (Laporan/Figura Mutu): klik tombol "Cetak" → `window.print()` dengan CSS `@media print` aktif → browser print dialog. Tidak ada request ke server.
- Kirim WA: UI menampilkan "Mengirim..." → toast sukses/gagal saat job selesai
- Semua CRUD: response langsung dari server, toast sukses/error muncul saat itu juga
- Audit log: ditulis async — ada kemungkinan delay kecil sebelum muncul di halaman Audit Log (acceptable)

## Update 2026-03-21 — Export Excel: Diferensiasi per Role

**Keputusan:** Export Excel untuk role Unit RS berjalan **synchronous** (langsung download), bukan queue. Queue hanya berlaku untuk Admin dan Direktur.

**Alasan:** Queue di ADR-002 awalnya dijustifikasi oleh volume data yang besar — lintas semua unit × semua indikator × 31 hari. Justifikasi ini **tidak berlaku** untuk Unit RS yang hanya mengekspor data unitnya sendiri: paling banyak ~31 hari × 5–10 indikator aktif per unit. `maatwebsite/laravel-excel` menyelesaikan ini dalam hitungan milidetik. Menerapkan queue hanya menambah kompleksitas infrastruktur (Horizon worker, notifikasi bell, lifecycle download) untuk masalah yang tidak ada.

Dua path berdasarkan role bukan over-engineering — ini mencerminkan perbedaan nyata antara dua user dengan kebutuhan yang berbeda. Menyeragamkan hanya karena "satu flow lebih simple" justru mengorbankan pengalaman Unit RS yang menggunakan sistem ini setiap hari di mobile.

**Implikasi UX untuk Unit RS:**
- Tidak ada bell notification untuk Export Excel
- Tidak ada flow *"sedang diproses... anda akan diberi tahu"*
- Tombol Export Excel → langsung download → toast sukses atau error
- Konsisten dengan Export PDF yang juga menggunakan queue (ADR-016)

---

## Print Architecture Decision (2026-03-21)

**"Export PDF" ≠ "Cetak"** — dua aksi berbeda:

| Tombol | Mekanisme | Output |
|--------|-----------|--------|
| Unduh PDF | Gotenberg + spatie/laravel-pdf (server-side, asynchronous via Queue) | File `.pdf` ter-download |
| Cetak | CSS `@media print` + `window.print()` | Browser print dialog |

`window.print()` menggunakan layout `@media print` yang dirancang khusus (header/footer stripped, pagination benar, font size sesuai kertas). Bukan "screenshot" — hasilnya proper print layout selama CSS @media print ditulis dengan benar.

*Update (ADR-016):* Export PDF kembali dinaikkan ke queue background (asynchronous) karena perpindahan engine dari `dompdf` murni PHP ke headless Chromium (`Gotenberg`). Proses render HTML + JS (Chart.js) membutuhkan waktu ~1–3 detik sehingga mem-block request HTTP terlalu lama (tidak optimal untuk UX). Pengguna akan mendapatkan notifikasi saat file siap diunduh.

---

## Lihat Juga

| ADR | Relevansi |
|-----|-----------|
| [ADR-003](003-ux-principles-decisions.md) | Nielsen Heuristic #1 (Visibility of System Status) yang mendasari keputusan feedback synchronous |
| [ADR-005](005-no-rest-api-filament-server-side.md) | Arsitektur Filament server-side menjadi alasan mengapa feedback synchronous bisa dijamin tanpa REST API |
| [ADR-006](006-file-storage-cloudflare-r2.md) | Output dari Excel queue job (Admin/Direktur) disimpan sementara di Cloudflare R2 sebelum didownload |
| [ADR-007](007-mysql-vs-postgresql.md) | PostgreSQL MVCC + `DB::transaction()` menjamin konsistensi snapshot saat Excel job berjalan — tanpa perlu export locking |
| [ADR-008](008-software-engineering-principles.md) | Prinsip 6 (Fail Fast) — job har




