# ADR-011 — Input N=0, D=0: Representasi "Tidak Ada Pasien/Tindakan"
**Tanggal:** 2026-04-08
**Status:** Accepted

---

## Konteks

Review pembimbing (8 April 2026) mengidentifikasi masalah nyata di lapangan: unit seperti Ruang Operasi (OK) terkadang tidak ada tindakan dalam 1 hari. Sistem sebelumnya memblokir input D=0 dengan alasan pembagian tidak valid, sehingga unit tersebut tidak bisa merekam kondisi "tidak ada operasi hari ini."

Dua skenario yang perlu dibedakan:
1. **Belum diisi** — unit lupa/belum sempat input (baris tidak ada di `daily_inputs`)
2. **Tidak ada pasien/tindakan** — unit sengaja merekam "hari ini tidak ada kegiatan" (baris ada, N=0, D=0)

Ketika sistem tidak bisa membedakan keduanya, monitoring salah membaca unit yang "sudah lapor tidak ada pasien" sebagai "unit belum mengisi." Ini menghasilkan reminder WA yang tidak relevan dan data monitoring yang tidak akurat.

---

## Keputusan

**N=0 DAN D=0 diizinkan** sebagai input valid dengan makna: *"tidak ada pasien/tindakan hari ini."*

---

## Konsekuensi

### Schema

Constraint `daily_inputs.denominator_value` diubah:
```
// Sebelum (ERD v1.7):
CHECK denominator_value > 0

// Sesudah (ERD v1.8):
CHECK denominator_value >= 0 AND (denominator_value > 0 OR numerator_value = 0)
```

Artinya:
- D > 0 → valid (ada pasien, ada data)
- D = 0 DAN N = 0 → valid (tidak ada pasien hari itu)
- D = 0 DAN N > 0 → **invalid** (secara klinis tidak mungkin)
- D < 0 atau N < 0 → **invalid** (diblokir di Form Request)

### Validasi (StoreDailyInputRequest)

Layer validasi Form Request (bukan hanya DB):
```php
// Aturan:
'numerator_value'   => ['required', 'numeric', 'min:0'],
'denominator_value' => ['required', 'numeric', 'min:0'],
// Custom rule: jika D = 0 maka N harus = 0
// Custom rule: jika D > 0 maka N <= D
```

### Formula Kalkulasi (LaporanService — ADR-008 Prinsip 1 SSOT)

Capaian bulanan mengecualikan baris D=0:
```php
// Hanya baris dengan D > 0 yang masuk perhitungan
->where('denominator_value', '>', 0)
->selectRaw('SUM(numerator_value) as total_n, SUM(denominator_value) as total_d')
```

Jika **semua hari** dalam bulan adalah N=0, D=0 → capaian = `null` / status "Belum Ada Data" (bukan pembagian nol).

Berlaku untuk semua agregasi: bulanan, triwulan, semester, tahunan.

### Status Kalender Unit RS

| Kondisi | Status Visual | Warna |
|---------|-------------|-------|
| Row tidak ada di `daily_inputs` | Belum Diisi | Merah |
| Row ada, D > 0 | Terisi | Biru |
| Row ada, N=0 dan D=0 | Tidak Ada Pasien | Abu-abu |
| `submission_periods.is_open = false` | Terkunci | Gelap |

### Monitoring Admin

Unit yang merekam N=0, D=0 hari ini dihitung sebagai **sudah mengisi** — tidak muncul di daftar "Belum Isi Hari Ini." Sistem membedakan antara "tidak melapor" dan "melapor bahwa tidak ada kegiatan."

---

## Alternatif yang Ditolak

**Biarkan kosong (tidak ada row)** — ditolak karena tidak bisa dibedakan dari "lupa mengisi." Monitoring akan terus menampilkan unit sebagai "belum isi" dan mengirim reminder yang tidak relevan.

---

## Lihat Juga

| ADR | Relevansi |
|-----|-----------|
| [ADR-004](004-input-data-harian-vs-bulanan.md) | Input harian N+D — dasar desain input data |
| [ADR-008](008-software-engineering-principles.md) | SSOT formula capaian — semua kalkulasi memanggil LaporanService |
