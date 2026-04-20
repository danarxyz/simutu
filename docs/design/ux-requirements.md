# UX Requirements — SIMUTU
*Konsolidasi Temuan Riset & Kebutuhan Developer*

## 1. Journey Admin (Setup & Monitoring)

| Fitur | Kebutuhan UX / Developer | Alasan / Temuan |
| :--- | :--- | :--- |
| **Setup Awal** | Dashboard menampilkan widget checklist setup (Unit, User, Kamus, Buku, Pemetaan). | Mencegah admin baru merasa bingung (empty dashboard). |
| **Alur Wizard** | Gunakan Wizard (Step 1-4) untuk Tambah Kamus Indikator. | Menyederhanakan 21 field yang harus diisi. |
| **Monitoring** | Tambahkan kolom "Terakhir Reminder" dan tombol "Kirim Reminder WA" per unit. | Memudahkan admin follow-up unit yang belum lapor. |
| **Laporan** | Gunakan **Progressive Disclosure** (default ringkasan, expand untuk rincian bulan). | Mengurangi beban visual pada tabel lebar. |
| **Filter** | Auto-load laporan dengan default "Bulan/Tahun Berjalan". Simpan filter di session. | Mengurangi jumlah klik yang dibutuhkan sebelum data muncul. |

---

## 2. Journey Unit RS (Input & Evaluasi)

### Persona 1: Petugas Operasional (HP/Mobile)
- **Dashboard Actionable:** Tampilkan badge besar "Belum Isi" di Dashboard sebagai tombol navigasi utama.
- **Feedback "All Done":** Setelah semua indikator hari ini diisi, tampilkan pesan sukses "✓ Semua tugas hari ini selesai!" di Dashboard.
- **Input Susulan (Backfill):** Berikan label kuning terang "Pengisian Susulan" dan teks pengingat tanggal pada form backfill.
- **Penyederhanaan Terminologi:** Gunakan Pembilang/Penyebut untuk menghindari kebingungan numerator/denominator.

### Persona 2: Manajer Unit (PC/Desktop)
- **Tampilan Tabel Tren:** Manajer harus bisa melihat tren 12 bulan di layar lebar tanpa harus scroll horizontal berlebih (gunakan responsive table).
- **PDSA Management:** Halaman khusus untuk mengisi form evaluasi 3 bulanan (P-D-S-A) dengan status "Draft" vs "Submitted".
- **Download Laporan:** Tombol export PDF/Excel diletakkan di posisi strategis (Top Right) area laporan.

---

## 3. Heuristik & Standar Keamanan UI

- **Error Prevention:** Berikan konfirmasi dialog sebelum menghapus Pemetaan atau menonaktifkan Unit.
- **Aksi Destruktif:** Tombol Hapus harus berwarna merah dan diletakkan berjauhan dengan tombol Simpan.
- **Consistency:** Semua tabel harus memiliki pagination di bawah-kanan dan search bar di atas-kiri.
- **Visibility of System Status:** Tampilkan skeleton loader saat data sedang dimuat (bukan sekadar layar putih).
