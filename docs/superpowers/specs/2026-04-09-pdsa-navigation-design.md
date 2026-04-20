# Spec: PDSA Navigation — Multi-Indikator

**Tanggal:** 2026-04-09  
**Status:** Approved  
**Konteks:** ADR-012, PRD §13

---

## Masalah

Navigasi ke form PDSA saat ini hanya dari satu banner di dashboard yang hardcoded untuk 1 indikator. Jika ada 2+ indikator yang trigger PDSA bersamaan, user tidak bisa menemukan atau mengakses semuanya.

---

## Scope: 3 File

| File | Jenis | Perubahan |
|------|-------|-----------|
| `prototype/unit-rs/dashboard.html` | Modify | Upgrade banner PDSA |
| `prototype/unit-rs/pdsa-list.html` | **Baru** | Halaman list semua pending PDSA |
| `prototype/unit-rs/pdsa-form.html` | Modify | Tambah konteks "X dari Y" di header |

---

## Detail Perubahan

### 1. `dashboard.html` — Upgrade Banner PDSA

Banner saat ini:
- Teks hardcoded "1 indikator tidak tercapai 3 bulan berturut-turut"
- `onclick` langsung ke `pdsa-form.html`

Setelah:
- Teks: **"2 indikator perlu tindak lanjut PDSA"** (hardcode N=2 untuk demo)
- `onclick` → `pdsa-list.html`
- Subtext: "Lihat daftar indikator →"

### 2. `pdsa-list.html` — Halaman Baru

Header: "Tindak Lanjut PDSA" + back ke `dashboard.html`

Setiap item menampilkan:
```
┌────────────────────────────────────────────┐
│ ⚠  Waktu Tanggap Pelayanan Dokter         │
│    Unit IGD · Target ≥ 100%               │
│                                            │
│    Jan ✗95%   Feb ✗93%   Mar ✗94%         │
│    Tidak tercapai 3 bulan berturut-turut   │
│                                            │
│    [Belum Diisi]    [Isi Form PDSA →]     │
└────────────────────────────────────────────┘
```

Contoh data: 2 indikator pending —
- "Waktu Tanggap Pelayanan Dokter" (Jan ✗95%, Feb ✗93%, Mar ✗94%) → status: Belum Diisi
- "Kepatuhan Cuci Tangan" (Nov ✗82%, Des ✗79%, Jan ✗81%) → status: Belum Diisi

Tap "Isi Form PDSA" → `pdsa-form.html`

### 3. `pdsa-form.html` — Konteks "X dari Y"

Header saat ini: "Tindak Lanjut PDSA" tanpa konteks urutan.

Setelah: subheader di bawah judul menampilkan **"Indikator 1 dari 2"** (hardcode untuk demo).

Back button: `history.back()` tetap (kembali ke `pdsa-list.html` dalam flow normal).

---

## Yang Tidak Diubah

- `histori-kalender.html` — tetap kalender pengisian, tidak ada monthly cards
- `tren-laporan.html` — tetap read-only, tidak ada entry point PDSA
- `daftar-indikator.html` — tidak ada badge PDSA di kartu indikator

---

## Bukti Visual yang Tersedia Setelah Implementasi

1. Dashboard → banner "2 indikator" terlihat
2. Tap banner → `pdsa-list.html` → 2 kartu dengan 3 bulan merah masing-masing
3. Tap "Isi Form PDSA" → `pdsa-form.html` → header "Indikator 1 dari 2" + context card 3 bulan

Flow ini membuktikan: sistem mendeteksi multi-indikator, menampilkan bukti 3 bulan tidak tercapai, dan mengarahkan user ke form satu per satu.
