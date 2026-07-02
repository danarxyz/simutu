# Design Backlog — Belum Dibangun

Diekstrak dari audit `docs/design/_archive/` (2026-07-02). Setiap item di bawah adalah **usulan**, bukan deskripsi kondisi kode saat ini. Prioritas belum ditentukan; diskusikan sebelum dikerjakan.

## Bug (bukan backlog — perlu fix segera)

- **Skip-link rusak.** `AdminPanelProvider.php` dan `UnitPanelProvider.php` render `<a href="#main-content">` tapi tidak ada elemen dengan `id="main-content"` di manapun (termasuk vendor Filament). Fitur aksesibilitas ini terlihat ada tapi nonfungsional untuk keyboard/screen-reader user. Fix: tambahkan `id="main-content"` ke elemen `<main class="fi-main">` Filament (via renderHook atau override), atau ubah target skip-link.

## Component library orphaned — putuskan pakai atau hapus

`components/table/{th,row-tidak-tercapai,empty-state}.blade.php`, `components/card/{kpi,export,unit-status}.blade.php`, `components/badge/{category,status,urgency}.blade.php` dibuat sesuai spec lama tapi nol pemakaian di halaman manapun (`kpi.blade.php` yang dipakai admin-home.blade.php beda dari yang di komponen `card/kpi.blade.php` — perlu dicek ulang mana yang asli dipakai). Sebelum menulis DESIGN.md komponen baru, cek lagi apakah komponen ini masih relevan: kalau ya, pasang ke halaman yang sesuai; kalau tidak, hapus supaya tidak ada dua sumber kebenaran untuk styling yang sama.

## Usulan UX/desain dari dokumen lama yang mungkin masih worth dipertimbangkan

- **Toast durasi bertingkat per severity** (success singkat, error tidak auto-dismiss/perlu aksi). Saat ini semua toast pakai default Filament 6000ms tanpa pembedaan.
- **Toast position bottom-right.** Saat ini top-right (default Filament). Cek dulu apakah top-right sudah cukup baik sebelum override.
- **Sticky bottom form actions** untuk form panjang (selain `InputHarian` yang sudah punya dirty-guard sendiri) — mengurangi scroll-to-submit di form Admin yang panjang.
- **Breadcrumb dengan `aria-current="page"`** di halaman form multi-level.
- **Error summary component**: fokus otomatis + ringkasan error di atas form saat submit gagal (bukan hanya inline per-field).
- **Tooltip pada field disabled** yang menjelaskan alasan (mis. "periode terkunci") alih-alih hanya banner statis terpisah — bisa membantu konteks langsung di field-nya, meski banner yang ada sekarang sudah cukup jelas.
- **Ringkasan pagination eksplisit** ("Menampilkan 1-20 dari 68") di tabel besar.
- **Fallback text/aria-label untuk chart** (`WaTrafficChartWidget` dan chart lain berbasis Chart.js) — saat ini tidak ada alternatif teks untuk screen reader.
- **`alt` text personalisasi pada gambar tanda tangan** (saat ini generik `alt="ttd"` di semua PDF export) — ganti jadi `alt="Tanda tangan {nama user}"` untuk aksesibilitas dokumen PDF.

## Klaim desain lama yang sudah ditolak implementasi (jangan diusulkan ulang tanpa diskusi)

- **"Triage list harus satu list gabungan, bukan 3 section terpisah."** Kode aktual sengaja pakai 3 section (Segera/Hari ini/Lainnya) dengan collapse independen. Ini kemungkinan keputusan sadar saat implementasi, bukan penyimpangan tak disengaja — konfirmasi dengan pemilik produk sebelum "memperbaiki" balik ke versi lama.
- **Diferensiasi UI Admin vs Direktur/Manajemen** (toast disabled, modal read-only) — role sudah di-rename ke `manajemen` dan tidak ada gating berbasis role di `AdminHome.php`. Kalau read-only enforcement dibutuhkan, itu keputusan produk baru, bukan restorasi fitur lama.
