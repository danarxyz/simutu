
# Spec: Prototype Visual — Revisi N=0, D=0 (ADR-011)

**Tanggal:** 2026-04-08  
**Status:** Draft — menunggu review  
**Terkait:** ADR-011, PRD §7

---

## Tujuan

Membuktikan secara visual bahwa revisi mandatory input (ADR-011) sudah terimplementasikan di prototype. Saat ini ADR dan PRD sudah benar, tapi 3 file prototype belum mencerminkan state "Tidak Ada Pasien" (N=0, D=0).

---

## Scope

3 file yang diupdate:

| File | Perubahan |
|------|-----------|
| `prototype/unit-rs/form-input-harian.html` | Tombol shortcut + preview state khusus |
| `prototype/unit-rs/histori-kalender.html` | Status abu-abu di kalender + legend |
| `prototype/admin/monitoring.html` | Status baru di tabel + stat card + filter tab |

---

## Pendekatan: Ilustratif

Tambah visual state **dan** contoh data nyata, agar reviewer bisa melihat state "Tidak Ada Pasien" bekerja dalam konteks — bukan hanya sebagai entri legend.

---

## Detail Perubahan

### 1. `form-input-harian.html`

**Tombol shortcut** di bawah field Denominator:
- Label: "Tidak ada pasien/tindakan hari ini"
- Ikon: `block` (Material Symbols)
- Default: tidak aktif, style outline abu-abu
- Saat diklik:
  - Field N dan D terisi `0` dan di-`disabled`
  - Tombol berubah aktif (background abu-abu, teks lebih gelap, ikon `×` untuk cancel)
  - Preview capaian ganti dari box biru menjadi box abu-abu dengan teks "Tidak Ada Pasien — tidak masuk perhitungan capaian"
- Helper text di bawah tombol: `"N=0, D=0 — hari ini tidak dihitung dalam rata-rata bulanan"`
- Klik tombol lagi → cancel, field kembali enabled dan kosong

**State default** (sebelum klik): form tetap seperti sekarang — nilai 80/100, preview 80%.

### 2. `histori-kalender.html`

**CSS class baru:**
```css
.day-no-patient {
  background: #f1f5f9;  /* slate-100 */
  color: #94a3b8;        /* slate-400 */
  cursor: pointer;
}
```

**Contoh hari:** tanggal 8 dan 9 April diganti dari `day-filled` ke `day-no-patient`. Saat diklik → `form-edit-harian.html`.

**Progress summary:** teks diubah menjadi:
- "9 terisi · 2 tidak ada pasien · 3 terlewat · 15 belum tiba"
- Tambah counter abu-abu untuk "tidak ada pasien"

**Legend** — tambah entri ke-5 (di antara Terisi dan Terlewat):
```
■ Terisi (biru)
■ Tidak Ada Pasien (abu)   ← BARU
○ Terlewat (merah dashed)
◯ Hari ini (biru border)
  Belum tiba (faded)
```

### 3. `monitoring.html`

**Data UNITS** — tambah status `'tidak_ada_pasien'` ke 2 unit:
- `OK / Bedah` → status `'tidak_ada_pasien'`, hariIni: 4 (semua submit N=0,D=0)
- `VK / Kebidanan` → status `'tidak_ada_pasien'`, hariIni: 5

Pilihan OK/Bedah disengaja: ADR-011 menyebut "Ruang Operasi" sebagai contoh utama kasus ini.

**Stat card baru** (grid jadi 5 kolom):
- Label: "Tidak Ada Pasien"
- Angka: 2, warna abu-abu (`#6b7280`)
- Ikon: `block`, background abu-abu muda

**Tab filter** — tambah: `Tidak Ada Pasien (2)`

**Render tabel** — logika baru untuk status `tidak_ada_pasien`:
- Kolom "Hari Ini": badge abu-abu "Tidak Ada Pasien", sub-text "N=0, D=0 · sudah dilaporkan"
- **Tidak** muncul di tab "Belum"
- **Tidak** dapat tombol kirim WA reminder
- Posisi di tabel: setelah divider "Sudah Lengkap", sebelum divider "Belum Isi"

**Divider baru** di tabel (dalam mode `semua`):
```
✓ Sudah Lengkap Hari Ini — 14 unit   (hijau)
○ Tidak Ada Pasien — 2 unit           (abu)  ← BARU
✗ Belum Isi Hari Ini — 2 unit         (merah)
```

---

## Yang Tidak Diubah

- File lain di prototype (dashboard, laporan, dsb.) — tidak ada perubahan
- Logika navigasi antar halaman tetap sama
- Data unit selain yang disebutkan tidak diubah

---

## Success Criteria

Setelah update:
1. Buka `form-input-harian.html` → klik "Tidak ada pasien" → form menunjukkan state N=0,D=0 dengan preview abu-abu
2. Buka `histori-kalender.html` → tanggal 8 dan 9 terlihat abu-abu di kalender, muncul di legend
3. Buka `monitoring.html` → OK/Bedah dan VK/Kebidanan muncul di grup abu-abu, bukan di "Belum Isi"
