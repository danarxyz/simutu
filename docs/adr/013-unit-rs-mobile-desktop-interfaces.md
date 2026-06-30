# ADR-013 — Pemisahan Antarmuka Unit RS (Mobile & Desktop)
**Tanggal:** 2026-04-12
**Status:** Accepted

---

## Konteks

Dalam proses pengembangan UI/UX, terjadi perdebatan mengenai pendekatan desain untuk antarmuka "Unit Rumah Sakit". 
- **PRD (Product Requirement Document)** telah diperbarui untuk merefleksikan bahwa aplikasi ini sepenuhnya responsif.
- **UX Research** menemukan bahwa petugas lapangan/operasional unit justru mengakses sistem secara eksklusif menggunakan *Smartphone* (Mobile) dalam rutinitas pengisian data harian yang padat.
- Namun, ada kebutuhan manajerial (Kepala Ruangan/Manajer Unit) yang mengharuskan mereka memantau tren, mengevaluasi data, mengunduh laporan bulanan, dan mengisi siklus PDSA menggunakan layar lebar (Desktop/PC).

Jika kita memaksa kedua persona ini (Operator Harian vs Manajer) menggunakan satu antarmuka responsif (`hidden md:flex`, dll) dalam satu folder purwarupa (prototype), hal ini akan menyebabkan:
1. Kesulitan eksplorasi desain untuk desktop karena terikat pada DOM tree versi mobile.
2. Kode HTML prototype menjadi sangat membengkak dan sulit dibaca.
3. Kemungkinan merusak *margin/padding* di desain mobile yang sudah solid.

---

## Keputusan

1. **Pendekatan Sepenuhnya Responsive:** 
   Sistem SIMUTU menggunakan pendekatan desain yang sepenuhnya responsif (Responsive Web Design). Sistem ini dirancang untuk beradaptasi dengan baik di berbagai ukuran layar:
   - **Layar Lebar (Desktop):** Optimal untuk Admin/Komite Mutu dan pelaporan/monitoring manajerial.
   - **Layar Kecil (Mobile):** Optimal untuk Petugas Operasional Unit RS dalam melakukan input data harian di lapangan.
   Tidak ada pemisahan kaku "Mobile-first" atau "Desktop-first"; komponen antarmuka dirancang untuk fluid dan menyesuaikan *viewport* pengguna.

2. **Pemisahan Folder Prototipe (Prototyping Phase):**
   Selama fase purwarupa (*prototyping*), antarmuka untuk Unit RS akan dipisah menjadi dua folder:
   - `prototype/unit-rs/`: Desain khusus untuk *smartphone* (navigasi hub-and-spoke, bottom sheet).
   - `prototype/unit-rs-desktop/`: Desain khusus untuk layar monitor (menggunakan *sidebar* persisten, tabel lebar, form grid).

3. **Penggabungan pada Fase Development:**
   Pemisahan folder ini murni ditujukan untuk kecepatan iterasi UI/UX. Saat sistem ini dikembangkan oleh tim *Engineering* (menggunakan Laravel Blade/Vue/React), komponen dari kedua folder prototipe tersebut akan disatukan kembali secara logis ke dalam satu *codebase* komponen yang responsif menggunakan *Media Queries* Tailwind CSS.

---

## Konsekuensi

- Dokumen `PRD.md` dan `ux-research-unit-rs.md` harus diperbarui untuk mencerminkan dua persona Unit RS yang berbeda ini.
- Pembuatan folder baru `prototype/unit-rs-desktop/` beserta layout dasarnya yang mengambil inspirasi dari tata letak Admin.
- Tim *Engineering* perlu diberikan catatan yang jelas bahwa kedua desain (mobile dan desktop) adalah tampilan dari entitas/URL yang sama di sistem produksi nanti.
r baru `prototype/unit-rs-desktop/` beserta layout dasarnya yang mengambil inspirasi dari tata letak Admin.
- Tim *Engineering* perlu diberikan catatan yang jelas bahwa kedua desain (mobile dan desktop) adalah tampilan dari entitas/URL yang sama di sistem produksi nanti.
