# Design: Modal Validasi Indikator (Rekapan Harian)

**Tanggal:** 2026-06-14
**Halaman:** `RiwayatHarian` (Unit Panel)
**Role:** `penanggungjawab_unit` (PJ)

---

## Konteks

Modal ini dibuka oleh PJ saat mereview indikator satu per satu di tabel Rekapan Harian. PJ sudah melihat data capaian (N/D, persentase, status) dari tabel sebelum membuka modal, sehingga modal tidak perlu menampilkan data tersebut.

WA notification dikirim setelah **semua** indikator selesai direview (bukan per-indikator). Catatan juga muncul di kalender pengisi.

---

## State Machine

```
Buka modal
    │
    ├─ Belum ada keputusan ──→ [EDIT-FRESH]
    │                              Form langsung tampil
    │
    └─ Sudah ada keputusan ──→ [VIEW]
                                   Status card + footer CTA
                                       │
                                       └─ "Ubah Keputusan" ──→ [EDIT-EXISTING]
                                                                    Form pre-filled
                                                                        │
                                                                        └─ "← Batal" ──→ kembali ke [VIEW]
```

---

## Layout Per State

### STATE: VIEW

```
┌─────────────────────────────────────────┐
│  IN.RS.01 — Kelengkapan Rekam Medis     │
├─────────────────────────────────────────┤
│                                         │
│  ┌──────────────────────────────────┐  │
│  │  Valid                           │  │
│  │  12 Jun 2026, 14:23              │  │
│  │                                  │  │
│  │  Catatan:                        │  │
│  │  Data sudah lengkap dan...       │  │
│  └──────────────────────────────────┘  │
│                                         │
├─────────────────────────────────────────┤
│  [Tutup]              [Ubah Keputusan]  │
└─────────────────────────────────────────┘
```

### STATE: EDIT-FRESH

```
┌─────────────────────────────────────────┐
│  IN.RS.01 — Kelengkapan Rekam Medis     │
├─────────────────────────────────────────┤
│                                         │
│  ┌──────────────────┐ ┌──────────────┐ │
│  │  ✓  Valid        │ │ ✗ Tidak Valid│ │
│  └──────────────────┘ └──────────────┘ │
│                                         │
│  Catatan  (wajib jika Tidak Valid)      │
│  ┌─────────────────────────────────┐   │
│  │ B  I  •  1.                    │   │
│  │                                 │   │
│  └─────────────────────────────────┘   │
│  Catatan akan muncul di kalender        │
│  pengisi dan dikirim via WhatsApp       │
│  setelah semua indikator direview.      │
│                                         │
├─────────────────────────────────────────┤
│  [Batal]                      [Simpan]  │
└─────────────────────────────────────────┘
```

### STATE: EDIT-EXISTING

```
┌─────────────────────────────────────────┐
│  IN.RS.01 — Kelengkapan Rekam Medis     │
├─────────────────────────────────────────┤
│                                         │
│  Keputusan sebelumnya: Valid            │
│  12 Jun 2026, 14:23                     │
│  ─────────────────────────────────────  │
│                                         │
│  ┌──────────────────┐ ┌──────────────┐ │
│  │  ✓  Valid        │ │ ✗ Tidak Valid│ │
│  └──────────────────┘ └──────────────┘ │
│                                         │
│  Catatan  (wajib jika Tidak Valid)      │
│  ┌─────────────────────────────────┐   │
│  │ B  I  •  1.                    │   │
│  │                                 │   │
│  └─────────────────────────────────┘   │
│  Catatan akan muncul di kalender        │
│  pengisi dan dikirim via WhatsApp       │
│  setelah semua indikator direview.      │
│                                         │
├─────────────────────────────────────────┤
│  [← Batal]                    [Simpan]  │
└─────────────────────────────────────────┘
```

---

## Spesifikasi Komponen

### Modal Container
- **Heading:** `{kode} — {judul}` (dari baris tabel)
- **Width:** `md`
- **Implementasi:** Filament `Action` dengan `HasActions` trait (existing)

### Decision Toggle
- **Komponen:** `ToggleButtons` inline
- **Opsi:** `['approve' => 'Valid', 'reject' => 'Tidak Valid']`
- **Ikon:** `heroicon-s-check-circle` (Valid), `heroicon-s-x-circle` (Tidak Valid)
- **Warna:** `success` (Valid), `danger` (Tidak Valid)
- **Rationale ikon:** Warna + ikon memungkinkan pengenalan visual tanpa membaca label

### Catatan Field
- **Komponen:** `RichEditor`
- **Toolbar:** bold, italic, bulletList, orderedList
- **Required:** hanya jika decision = `reject`
- **Helper text:** "Catatan akan muncul di kalender pengisi dan dikirim via WhatsApp setelah semua indikator selesai direview."
- **Helper text tampil:** selalu (bukan conditional)

### Status Card (STATE: VIEW)
- Warna emerald jika Valid, merah jika Tidak Valid
- Konten: label keputusan + tanggal/jam + catatan (jika ada)

### Keputusan Sebelumnya (STATE: EDIT-EXISTING)
- Plain text di atas divider: `Keputusan sebelumnya: {Valid|Tidak Valid}` + tanggal/jam
- Bukan card — cukup teks ringan sebagai konteks

### Footer Buttons

| State | Kiri | Kanan |
|-------|------|-------|
| VIEW | Tutup (close modal) | Ubah Keputusan (trigger edit mode) |
| EDIT-FRESH | Batal (close modal) | Simpan |
| EDIT-EXISTING | ← Batal (kembali ke VIEW) | Simpan |

---

## Perubahan dari Implementasi Sekarang

| Aspek | Sekarang | Desain Baru |
|-------|----------|-------------|
| "Ubah Keputusan" | Tiny text link di dalam card | Outlined button di footer |
| Batal di edit mode | Tidak ada (hanya close modal) | Tombol "← Batal" kembali ke VIEW |
| Toggle ikon | Tidak ada ikon | `check-circle` + `x-circle` |
| Helper text catatan | Conditional (hanya saat reject) | Selalu tampil, teks diperbarui |
| Decision required | `editing` hidden field | State machine via `editing` (refactor minor) |

---

## Hal yang Tidak Berubah

- Backend logic (`approveIndicator`, `rejectIndicator`, `checkAndFinalizePeriod`) — tidak disentuh
- Sanitasi HTML catatan (`sanitizeRichNote`) — tidak disentuh
- Banner status di atas tabel (approved/pending) — tidak disentuh
- Kolom Aksi/Catatan Validasi di tabel — tidak disentuh
