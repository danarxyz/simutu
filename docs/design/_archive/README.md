# Arsip — Design System Lama (index.md, layer-1 s/d layer-6)

**Status: historis, sebagian besar tidak terverifikasi terhadap kode.**

Diarsipkan 2026-07-02 setelah audit 5-agent paralel membandingkan tiap klaim konkret di layer-2 s/d layer-6 terhadap kode aktual (`resources/css/filament/**`, `resources/views/**`, `app/Filament/**`). Hasil: rata-rata hanya ~25-35% klaim per file yang cocok dengan kode. Sisanya masuk salah satu dari:

- **Stale** — kode pernah/seharusnya begini, tapi sekarang beda (mis. warna hover nav, posisi toast).
- **Aspirasional** — ditulis sebagai rencana desain, tidak pernah diimplementasi (mis. tiered toast duration, sticky form actions, breadcrumb `aria-current`).
- **Orphaned** — komponen Blade dibuat persis sesuai dokumen (`components/table/*.blade.php`, `components/card/*.blade.php`, `components/badge/*.blade.php`) tapi **tidak pernah dipakai** di halaman manapun; halaman nyata styling sendiri secara ad-hoc.

Sumber kebenaran sekarang: **`PRODUCT.md`** dan **`DESIGN.md`** di root proyek (dibuat via skill `impeccable`, langsung diekstrak dari `theme.css` dan komponen yang benar-benar dipakai). File di folder ini disimpan untuk referensi historis dan sebagai sumber ide untuk `docs/design/backlog.md`, bukan untuk dipercaya sebagai deskripsi kondisi saat ini.

Jangan gunakan file di sini sebagai acuan implementasi tanpa verifikasi ulang ke kode.
