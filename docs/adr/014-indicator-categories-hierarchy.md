# ADR 014: Perubahan Hierarki Kategori Indikator Mutu (Starkes 2022)

**Tanggal:** 2026-03-11  
**Status:** Diterima

## Konteks
Pada rancangan awal, sistem SiMutu menggunakan terminologi "Layer" dengan 4 tingkatan: Nasional, Provinsi, Rumah Sakit, dan Unit. 
Setelah melakukan peninjauan dan diskusi dengan Super Admin yang mengacu pada "Kamus Profil Indikator Mutu Prioritas Starkes 2022", ditemukan bahwa kategorisasi tersebut tidak sepenuhnya sejalan dengan standar akreditasi resmi yang diterapkan oleh rumah sakit.

## Keputusan
Kami memutuskan untuk mengubah struktur "Layer" menjadi 4 hierarki Kategori Indikator Mutu yang resmi, yaitu:

1. **Nasional (INM)** - Indikator Nasional Mutu
2. **Prioritas RS (IMP-RS)** - Indikator Mutu Prioritas Rumah Sakit
3. **Prioritas Unit (IMP-Unit)** - Indikator Mutu Prioritas Unit
4. **Unit (IM-Unit)** - Indikator Mutu Unit

### Strategi Implementasi (Dua Lapis Penamaan)
Untuk menjaga agar antarmuka (UI) tetap bersih namun tetap *comply* dengan standar akreditasi, diterapkan pendekatan dua lapis:
1. **Nama Visual (UI):** Ditampilkan sebagai teks yang lebih ramah di layar, *badge*, *filter*, dan label ringkas (misal: "Nasional", "Prioritas RS", "Prioritas Unit", "Unit").
2. **Kode Resmi (Database/Detail):** Menyertakan singkatan resmi (INM, IMP-RS, IMP-Unit, IM-Unit) di dalam *dropdown* form, laporan formal, halaman detail, dan *value* di database (`nasional`, `imp_rs`, `imp_unit`, `unit`).

### Skema Visual Baru
Masing-masing kategori akan memiliki *dot indicator* atau warna *badge* yang distinct:
*   🔵 **Nasional**: Dot warna Biru Indigo (`#6366f1`)
*   🟢 **Prioritas RS**: Dot warna Hijau (`#16a34a`)
*   🟡 **Prioritas Unit**: Dot warna Kuning/Oranye (`#d97706`)
*   ⚪ **Unit**: Dot warna Abu-abu (`#6b7280`)

## Konsekuensi
- Kolom `layer` di database (Tabel `indicators`) harus diubah enumerasinya dari `'nasional | provinsi | rs | unit'` menjadi `'nasional | imp_rs | imp_unit | unit'`.
- Perlu penyesuaian teks dan warna badge di seluruh file UI/Prototipe (`Nasional`, `Prioritas RS`, `Prioritas Unit`, `Unit`).
- Seluruh dokumen spesifikasi (*Product Requirement Document*, *Entity Relationship Diagram*) yang menyebutkan `Layer` telah diperbarui dengan terminologi baru ini.