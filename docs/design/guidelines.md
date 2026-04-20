# Design Guidelines — SIMUTU
*Versi Ringkas untuk Implementasi Laravel + Filament*

## 1. Identitas Visual & Branding
**Primary Theme:** Clinical Precision (Professional, Trusted, Clean).

**Filosofi Warna (White-Dominant & Accent-Only):**
Desain antarmuka **wajib** didominasi oleh warna putih (`#ffffff`) dan abu-abu terang untuk *background* dan area kerja utama (Minimalist & Enterprise-grade). Warna-warna solid *tidak boleh* mendominasi area layar (hindari *color-blocking* besar). Warna hanya digunakan secara fungsional sebagai **Aksen/Taksonomi** untuk menandakan hierarki, status, atau interaksi.

| Taksonomi Warna | Nilai / Token | Penggunaan (Hanya sebagai Aksen) |
| :--- | :--- | :--- |
| **Primary (Aksi Utama)** | `#F3900F` | Tombol CTA (Submit/Save), Link aktif, Outline ringkas pada elemen fokus. (Orange RS Prima Medika) |
| **Secondary (Aksi Alternatif)**| `#f3f4f6` (Bg) | Tombol batal/kembali, Border tabel, Teks sekunder. |
| **Success (Positif)** | `#16a34a` | Status "Tercapai", Badge "Selesai", Ikon centang. Teks warna hijau atau *light background* (`#dcfce7`). |
| **Danger (Negatif/Kritis)** | `#dc2626` | Status "Tidak Tercapai", Tombol Hapus (Destructive), Pesan Error. Teks warna merah atau *light background* (`#fee2e2`). |
| **Warning (Perhatian)** | `#d97706` | Peringatan Deadline, Badge "Draft", Tugas PDSA/Evaluasi. |
| **Font Family** | `Inter` | Sans-serif modern (default Tailwind). Fokus pada tipografi yang tajam dan hierarki ukuran teks (H1, H2, body). |

---

## 2. Arsitektur Antarmuka (Responsive Design)

Sistem menggunakan pendekatan desain responsif penuh (Responsive Web Design) untuk mengakomodasi berbagai perangkat:

| Persona | Akses Dominan | Pola Navigasi | Strategi UI |
| :--- | :--- | :--- | :--- |
| **Admin / Komite Mutu** | Desktop | Sidebar Persisten / Hamburger Menu | Responsive (Optimal untuk pengelolaan data) |
| **Petugas Unit RS** | Mobile | Hub-and-Spoke / Bottom Nav | Responsive (Optimal untuk tap & input cepat) |
| **Manajer Unit RS** | Desktop | Sidebar Persisten / Hamburger Menu | Responsive (Optimal untuk laporan & tabel) |

---

## 3. Komponen Kustom & Pola UX Khusus

### A. Input Data Harian (Unit RS)
- **Label Kontekstual:** Ganti "Numerator" → **"Pembilang"** dan "Denominator" → **"Penyebut"**.
- **Hint Dinamis:** Ambil definisi dari kamus indikator untuk diletakkan di bawah field.
- **Logika N=0, D=0:** Izinkan input 0/0 (Makna: Tidak ada pasien). Validasi: N tidak boleh > D.
- **Preview Capaian:** Tampilkan persentase secara real-time saat N dan D diisi.

### B. Monitoring Detail (Admin)
- **Accordion per Indikator:** Jangan heatmap flat. Gunakan accordion untuk hemat ruang.
- **View Toggle:** Admin bisa pilih tampilan **[Kalender/Heatmap]** atau **[Tabel Rincian N/D]**.

### C. PDSA (Plan-Do-Study-Act)
- **Trigger Otomatis:** Sistem mendeteksi rata-rata capaian Triwulan (Q1-Q4) "Tidak Tercapai" per mapping (sesuai ADR-012).
- **Banner Reminder:** Tampilkan di Dashboard Unit sebagai tugas non-blocking.
- **Status Badge:** Tambahkan badge `PDSA` di tabel laporan untuk indikator yang butuh tindak lanjut.

### D. Onboarding Dashboard
- **Checklist Progress:** Untuk Admin baru (Tambah Unit → User → Kamus → Buku → Pemetaan).

---

## 4. Logika Feedback & Keamanan UI

- **Toast Undo:** Tampilkan tombol "Undo/Aktifkan Kembali" selama 5 detik setelah aksi Nonaktifkan.
- **Permission Policy:** Sembunyikan (*Hide*) elemen UI jika user tidak punya izin, jangan hanya di-*disable*.
- **Confirmation Dialog:** Wajib untuk aksi destruktif (Hapus, Nonaktifkan, Kirim WA).
- **Empty States:** Gunakan ilustrasi minimalis + CTA "Tambah [Entitas]" daripada layar kosong.

---

## 5. Konfigurasi Tailwind (untuk `tailwind.config.js`)
```javascript
theme: {
    extend: {
        colors: {
            primary: {
                50: '#fff7ed',
                500: '#F3900F', // Brand Primary (RS Prima Medika Orange)
                600: '#d97706',
            }
        }
    }
}
```

