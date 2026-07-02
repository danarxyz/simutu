# SIMUTU Design System — Layer 3: Communication Patterns

> Bagaimana SIMUTU berbicara ke user.

**Prinsip utama:** Interupsi harus proporsional dengan urgensi.

Sebelum memilih pattern komunikasi apapun, tanya:
> *Seberapa penting ini dibandingkan apa yang sedang user lakukan?*

---

## Hierarki Interupsi — 4 Level

```
Level 0: Inline  → tidak interupsi sama sekali
Level 1: Toast   → interupsi minimal, auto-dismiss
Level 2: Banner  → persisten, butuh awareness tapi tidak butuh aksi segera
Level 3: Modal   → blokir semua interaksi, butuh keputusan eksplisit
```

**Aturan emas:** gunakan level serendah mungkin yang masih komunikatif.
Modal adalah last resort, bukan default.

---

## Level 0 — Inline Feedback

Untuk validasi form, status perubahan kecil, konfirmasi non-kritis.
Tidak ada elemen baru yang muncul. Komponen yang sudah ada berubah state.

### Inline Validation

```html
<div class="space-y-1.5">
  <label class="text-sm font-medium text-primary">
    Nilai N
  </label>
  <input
    type="number"
    class="border-danger outline-danger"
    aria-invalid="true"
    aria-describedby="n-error"
  />
  <p id="n-error"
     class="text-xs text-danger flex items-center gap-1"
     role="alert">
    <i class="ti ti-alert-circle text-sm" aria-hidden="true"></i>
    Nilai N tidak boleh melebihi nilai D
  </p>
</div>
```

- `role="alert"` — screen reader langsung mengumumkan error tanpa user navigasi ke sana
- `aria-describedby` — menghubungkan input ke pesan error
- Screen reader membaca: *"Nilai N, invalid. Nilai N tidak boleh melebihi nilai D."*

### Kapan Pakai Inline

```
✅ Validasi form field
✅ Character count pada textarea
✅ Password strength indicator
✅ Konfirmasi data tersimpan (border field berubah hijau sejenak)
```

---

## Level 1 — Toast

Feedback transien. Muncul, lalu hilang sendiri.
User tidak perlu melakukan apapun.

### Durasi

```
Success: 3000ms  → cukup dibaca, tidak mengganggu lama
Info:    4000ms  → sedikit lebih lama karena informatif
Warning: 5000ms  → perlu waktu lebih untuk dibaca
Error:   0ms     → TIDAK auto-dismiss. Error butuh aksi.
```

> **Penting:** Error toast yang auto-dismiss berbahaya — user mungkin tidak sempat
> baca sebelum hilang.

### Posisi

**Bottom-right.** Bukan top-right — topbar dan alert banner ada di top.
Bottom-right tidak bentrok dengan hierarki visual yang sudah ada.

### Struktur

```html
<!-- Toast success / info / warning -->
<div
  role="status"
  aria-live="polite"
  class="fixed bottom-4 right-4 z-50
         bg-white border border-default rounded-lg
         px-4 py-3 flex items-start gap-3
         shadow-modal w-80
         motion-safe:animate-[slideUp_150ms_ease-out]"
>
  <i class="ti ti-check text-success text-base mt-0.5 flex-shrink-0"
     aria-hidden="true"></i>
  <div class="flex-1 min-w-0">
    <p class="text-sm font-medium text-primary">WA berhasil dikirim</p>
    <p class="text-xs text-secondary mt-0.5">
      Laboratorium · 19 Mei 2026, 09:14
    </p>
  </div>
  <button
    class="text-tertiary hover:text-primary flex-shrink-0"
    aria-label="Tutup notifikasi"
  >
    <i class="ti ti-x text-sm" aria-hidden="true"></i>
  </button>
</div>

<!-- Toast error — tidak auto-dismiss -->
<div
  role="alert"
  aria-live="assertive"
  class="fixed bottom-4 right-4 z-50 ...">
  ...
</div>
```

- `aria-live="polite"` untuk success/info/warning
- `aria-live="assertive"` untuk error — menginterupsi screen reader yang sedang berbicara

### Konten Toast

Toast selalu punya **konteks spesifik**, bukan pesan generik.

```
SALAH: "Berhasil."
BENAR: "WA berhasil dikirim ke Laboratorium."

SALAH: "Gagal."
BENAR: "WA gagal dikirim ke Laboratorium. Nomor tidak terdaftar di Fonnte."
```

### Kapan Toast vs Banner

```
Toast  → aksi berhasil/gagal yang user trigger sendiri
Banner → kondisi sistem yang persisten dan perlu awareness terus-menerus
```

Deadline hampir habis = banner, bukan toast. Kondisi ini persisten sampai
deadline lewat — tidak tepat kalau hanya muncul sekali lalu hilang.

---

## Level 2 — Banner

Persisten. Tidak hilang sendiri. Butuh awareness tapi tidak memblokir kerja.

### System Banner (Info/Warning Global)

Muncul di bawah topbar, di atas semua konten.

```html
<div
  role="status"
  class="px-4 py-2.5 flex items-center justify-between
         bg-warning-50 border-b border-warning-200"
>
  <div class="flex items-center gap-2 text-sm">
    <i class="ti ti-alert-triangle text-warning-600 text-base"
       aria-hidden="true"></i>
    <span class="text-warning-800">
      Periode Mei 2026 tutup dalam
      <strong class="font-medium">2 hari</strong>
      · 3 unit belum mengisi
    </span>
  </div>
  <a href="/monitoring"
     class="text-xs font-medium text-warning-700
            hover:text-warning-900 motion-safe:transition">
    Kirim Reminder WA →
  </a>
</div>
```

### Urgency Warna Banner

```
> 7 hari  → bg-gray-50    border-gray-200    (informational)
≤ 7 hari  → bg-warning-50 border-warning-200 (perhatian)
≤ 3 hari  → bg-orange-50  border-orange-200  (urgent)
≤ 1 hari  → bg-danger-50  border-danger-200  (kritis)
```

### Inline Section Banner (Error di Dalam Halaman)

```html
<div
  role="alert"
  class="rounded-lg border border-danger-200 bg-danger-50
         px-4 py-3 flex items-start gap-3"
>
  <i class="ti ti-alert-circle text-danger-600 text-base mt-0.5"
     aria-hidden="true"></i>
  <div>
    <p class="text-sm font-medium text-danger-800">
      Export gagal diproses
    </p>
    <p class="text-xs text-danger-700 mt-0.5">
      Gotenberg tidak merespons. Coba lagi dalam beberapa menit.
    </p>
  </div>
</div>
```

---

## Level 3 — Modal

Blokir semua interaksi. Butuh keputusan eksplisit dari user.

### Kapan Modal Wajib

```
✅ Konfirmasi aksi destruktif (hapus data, reject revision)
✅ Input yang butuh fokus penuh (tanda tangan digital, password konfirmasi)
✅ Preview dokumen sebelum submit
```

### Kapan Modal Dilarang

```
❌ Konfirmasi aksi yang reversible ("Apakah kamu yakin ingin menyimpan?")
❌ Menampilkan informasi saja — gunakan inline atau panel
❌ Form yang bisa muat di halaman
❌ Error message — gunakan toast atau inline
```

### Struktur Modal

```html
<div
  role="dialog"
  aria-modal="true"
  aria-labelledby="modal-title"
  aria-describedby="modal-desc"
  class="fixed inset-0 z-50 flex items-center justify-center p-4"
  x-trap.noscroll="isOpen"
>
  <!-- Backdrop -->
  <div
    class="absolute inset-0 bg-black/45"
    @click="closeModal"
    aria-hidden="true"
  ></div>

  <!-- Panel -->
  <div class="relative bg-white rounded-xl border border-default
              shadow-modal w-full max-w-md p-6
              motion-safe:animate-[scaleIn_150ms_ease-out]">

    <h2 id="modal-title"
        class="text-base font-medium text-primary mb-1">
      Konfirmasi tanda tangan
    </h2>
    <p id="modal-desc"
       class="text-sm text-secondary mb-6">
      Masukkan password untuk menandatangani dokumen ini.
    </p>

    <!-- Content -->

    <!-- Actions — selalu di bawah, selalu right-aligned -->
    <div class="flex justify-end gap-2 mt-6 pt-4 border-t border-subtle">
      <button class="btn-secondary">Batal</button>
      <button class="btn-primary">Tanda Tangani</button>
    </div>
  </div>
</div>
```

- `x-trap.noscroll="isOpen"` — focus trap via Alpine Focus plugin (sudah include di Filament)
- Tombol destruktif selalu di kanan, selalu `btn-danger`, selalu setelah tombol batal

### Urutan Tombol Modal

```
[Batal / Sekunder]  [Aksi Utama / Destruktif]
```

Aksi destruktif tidak pernah di kiri. User yang panik tidak langsung eksekusi.

---

## Empty States

Empty state adalah komunikasi — bukan absensi konten.

### Tiga Jenis Empty State

**1. Empty karena belum ada data:**
```
Icon:  ilustrasi minimal, kontekstual (bukan icon generic folder)
Judul: "Belum ada indikator dipetakan"      → spesifik, bukan "Tidak ada data"
Sub:   "Mulai dengan menambahkan indikator ke unit ini."
CTA:   Button primary → aksi yang langsung menyelesaikan kekosongan
```

**2. Empty karena filter:**
```
Icon:  search/filter icon
Judul: "Tidak ada hasil"
Sub:   "Coba ubah filter atau kata kunci pencarian."
CTA:   Ghost button "Reset Filter"
```

**3. Empty karena success (triage kosong):**
```
→ Sudah dibahas di Layer 1 — success state
→ TIDAK ada CTA. Ini bukan empty — ini selesai.
```

> **Aturan:** CTA pada empty state harus mengarahkan ke aksi yang benar-benar
> menyelesaikan kekosongan. Bukan CTA generik "Hubungi Admin."

---

## Error States

### Tiga Jenis Error

| Jenis | Pattern | Keterangan |
|-------|---------|------------|
| Validation error | Level 0 inline, real-time saat blur | Summary di atas form jika banyak error |
| Action error (async gagal) | Level 1 toast, tidak auto-dismiss | Pesan spesifik |
| System error (halaman gagal load) | Full section error state | Tombol "Coba Lagi" per-section |

### Anatomi Pesan Error

Setiap pesan error harus punya tiga komponen:

```
1. Apa yang gagal
2. Kenapa gagal
3. Apa yang bisa dilakukan
```

```
SALAH: "Terjadi kesalahan."
SALAH: "Error 500."

BENAR: "WA gagal dikirim ke Laboratorium.       ← apa
        Nomor WA tidak terdaftar di Fonnte.      ← kenapa
        Perbarui nomor WA unit →"                ← apa yang bisa dilakukan
```

### System Error per Section

```html
<div class="rounded-lg border border-default bg-white p-8
            flex flex-col items-center text-center gap-3">
  <i class="ti ti-wifi-off text-2xl text-tertiary" aria-hidden="true"></i>
  <div>
    <p class="text-sm font-medium text-primary">
      Gagal memuat data triage
    </p>
    <p class="text-xs text-secondary mt-1">
      Koneksi ke server terputus.
    </p>
  </div>
  <button
    wire:click="$refresh"
    class="btn-secondary text-xs"
  >
    Coba Lagi
  </button>
</div>
```

Tombol "Coba Lagi" trigger refresh section — bukan refresh seluruh halaman.

---

## Communication untuk Direktur

Direktur tidak punya aksi. Pattern yang berlaku:

| Pattern | Admin | Direktur |
|---------|-------|----------|
| Toast | ✅ Untuk semua aksi | ❌ Tidak ada aksi |
| Banner | ✅ Kondisi sistem | ✅ Sama — kondisi sistem tetap perlu diketahui |
| Modal konfirmasi | ✅ Aksi destruktif | ❌ Tidak ada aksi |
| Modal preview | ✅ Preview dokumen | ✅ Preview dokumen |
| Inline validation | ✅ Semua form | ❌ Tidak ada form |

---

## Checklist Sebelum Merge

```
□ Setiap aksi async punya toast feedback (success DAN error)
□ Error toast tidak auto-dismiss
□ Toast punya konteks spesifik (bukan "Berhasil." saja)
□ Banner deadline menggunakan warna yang sesuai sisa hari
□ Modal punya aria-labelledby dan aria-describedby
□ Modal punya focus trap (x-trap)
□ Tombol destruktif di kanan, warna danger
□ Empty state punya CTA yang relevan (kecuali success state)
□ Pesan error punya 3 komponen: apa, kenapa, solusi
□ System error punya tombol "Coba Lagi" per-section
□ aria-live="polite" untuk success/info, "assertive" untuk error
```

---

*SIMUTU Design System — Layer 3 of 6*
*Layer sebelumnya: Layer 1 (Design Tokens), Layer 2 (Interactive States)*
*Layer berikutnya: Layer 4 (Component Patterns)*
