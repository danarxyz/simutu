# Layer 2 — Interactive State Matrix

Setiap komponen interaktif di SIMUTU punya 5 state. Tidak boleh ada komponen yang state-nya tidak terdefinisi.

```
default   → tidak ada interaksi
hover     → cursor di atas elemen
focus     → keyboard navigation aktif
active    → sedang ditekan / diklik
disabled  → tidak bisa diinteraksi
```

Plus dua state tambahan yang spesifik ke SIMUTU:

```
loading   → aksi sedang diproses (kirim WA, submit form)
error     → aksi gagal atau validasi tidak lulus
```

---

## Button

Button di SIMUTU ada tiga variant: **primary**, **secondary**, **ghost**.

**Primary (brand #F3900F):**
```
default:  bg-brand     text-white    border-brand
hover:    bg-brand-600 text-white    border-brand-600   duration-100
focus:    bg-brand     text-white    outline-2-brand    outline-offset-2
active:   scale-[0.98] bg-brand-700  duration-100
disabled: bg-gray-100  text-gray-400 border-gray-200    cursor-not-allowed
loading:  bg-brand     text-white    cursor-wait        [spinner hidden, text fade 50%]
error:    —            —             —                  [error di luar button, bukan di button]
```

**Secondary:**
```
default:  bg-white      text-gray-700  border-default
hover:    bg-gray-50    text-gray-900  border-strong     duration-100
focus:    bg-white      text-gray-700  outline-2-brand   outline-offset-2
active:   scale-[0.98]  bg-gray-100                     duration-100
disabled: bg-gray-50    text-gray-300  border-gray-100   cursor-not-allowed
loading:  bg-gray-50    text-gray-400  cursor-wait
```

**Ghost (teks saja, tidak ada border):**
```
default:  bg-transparent  text-brand
hover:    bg-brand-50     text-brand-600   duration-100
focus:    bg-transparent  text-brand       outline-2-brand
active:   bg-brand-100    scale-[0.98]
disabled: text-gray-300   cursor-not-allowed
```

**Aturan global semua button:**

```html
<button
  class="motion-safe:transition motion-safe:duration-100
         focus:outline-none focus-visible:outline-2
         focus-visible:outline-brand focus-visible:outline-offset-2
         disabled:cursor-not-allowed disabled:pointer-events-none"
>
```

`pointer-events-none` pada disabled — bukan hanya visual. Mencegah accidental click pada element yang secara visual sudah disabled.

---

## Input & Textarea

```
default:  bg-white   border-default  text-primary    radius-md
hover:    bg-white   border-strong                   duration-100
focus:    bg-white   border-strong   outline-2-brand outline-offset-2
active:   — (same as focus)
disabled: bg-gray-50 border-gray-100 text-gray-400   cursor-not-allowed
error:    bg-white   border-danger   outline-2-danger outline-offset-2
```

**Input numerik (N dan D di daily input):**

```html
<input
  type="number"
  inputmode="numeric"
  class="tabular-nums text-right"
  min="0"
/>
```

`inputmode="numeric"` — di mobile membuka numeric keyboard, bukan keyboard penuh.
`text-right` untuk angka — konsisten dengan tabel, tidak menimbulkan disorientasi saat user beralih dari input ke tabel.

---

## Select & Dropdown

```
default:  bg-white    border-default  text-primary
hover:    bg-gray-50  border-strong
focus:    bg-white    border-strong   outline-2-brand
active:   bg-gray-50
disabled: bg-gray-50  text-gray-400   cursor-not-allowed
```

**Dropdown item (option dalam list):**
```
default:   bg-white     text-primary
hover:     bg-brand-50  text-brand-800
selected:  bg-brand-50  text-brand-800  font-medium
           + checkmark icon di kanan
disabled:  text-gray-300
```

Checkmark pada selected item — bukan hanya background change. Layer kedua visual signal, consistent dengan three-layer principle.

---

## Checkbox & Radio

```
default unchecked:  border-default   bg-white
hover unchecked:    border-strong    bg-gray-50
focus:              outline-2-brand  outline-offset-2
checked:            bg-brand         border-brand     checkmark white
checked hover:      bg-brand-600     border-brand-600
disabled unchecked: border-gray-200  bg-gray-50       cursor-not-allowed
disabled checked:   bg-gray-300      border-gray-300
```

---

## Table Row

```
default:   bg-white
hover:     bg-gray-50                              duration-100
focus:     outline-2-brand outline-offset--1       (inset outline)
selected:  bg-brand-50  border-l-2-brand
error row: bg-red-50    border-l-2-danger          (indikator tidak tercapai)
```

`outline-offset--1` untuk focus pada row — outline inset, tidak mengganggu layout row di sekitarnya.

**Row clickable vs tidak:**

```html
<!-- Row clickable -->
<tr class="cursor-pointer motion-safe:transition motion-safe:duration-100
           hover:bg-gray-50 focus-within:bg-gray-50">

<!-- Row tidak clickable — tidak ada hover state -->
<tr class="">
```

Jangan tambahkan hover state ke row yang tidak bisa diklik. Hover state adalah affordance — berjanji bahwa klik akan melakukan sesuatu.

---

## Triage Item

```
[urgent]
default:  bg-red-50    border-l-3-danger  border-b-subtle
hover:    bg-red-100   border-l-3-danger  duration-100
focus:    bg-red-50    outline-2-danger   outline-offset--1

[perhatian]
default:  bg-white     border-l-3-warning border-b-subtle
hover:    bg-amber-50  border-l-3-warning duration-100
focus:    bg-white     outline-2-warning  outline-offset--1

[normal]
default:  bg-white     border-b-subtle
hover:    bg-gray-50                     duration-100
focus:    bg-white     outline-2-brand   outline-offset--1
```

Hover state triage item mengintensifkan background tint yang sudah ada — bukan mengganti dengan warna berbeda. Menjaga kontinuitas visual three-layer signal.

---

## Navigation Item (Sidebar)

```
default:  bg-transparent  text-secondary
hover:    bg-gray-100     text-primary      duration-100
focus:    bg-gray-100     outline-2-brand   outline-offset--1
active:   bg-brand-50     text-brand-800    font-medium
          border-l-2-brand
disabled: text-gray-300   cursor-not-allowed
```

Active state sidebar pakai `border-l-2` — lebih tipis dari triage item (3px). Sidebar indicator adalah navigational signal, bukan urgency signal. Beda makna, beda ketebalan.

---

## Badge & Status Chip

Badge tidak interaktif — dua state:

```
static:    [warna sesuai kategori]
dismissible hover: opacity-80, × icon muncul
```

Status chip (Tercapai / Tidak Tercapai) tidak pernah dismissible. Tidak ada hover state.

---

## Loading State per Komponen

**Button loading:**
```html
<button wire:loading.attr="disabled" wire:target="kirimWa">
  <span wire:loading.remove wire:target="kirimWa">
    Kirim WA
  </span>
  <span wire:loading wire:target="kirimWa"
        class="motion-safe:animate-pulse">
    Mengirim...
  </span>
</button>
```

Teks berubah, bukan spinner. *"Mengirim..."* lebih informatif dari rotating circle.

**Section loading (polling refresh):**
```html
<div wire:loading.delay.longest wire:target="$refresh"
     class="motion-safe:animate-pulse space-y-2">
  <!-- skeleton -->
</div>
```

---

## State yang tidak boleh ada

```
❌ Hover state pada non-interactive element
❌ Focus state yang invisible (outline: none tanpa replacement)
❌ Active state yang berlangsung > 200ms
❌ Loading state tanpa timeout handler
   → kalau request gagal setelah 10s, button kembali ke default + error
❌ Disabled state tanpa tooltip yang menjelaskan kenapa disabled
```

---

## Disabled dengan konteks

Setiap disabled state di SIMUTU harus punya tooltip yang menjelaskan alasannya — banyak conditional state (periode terkunci, permission, dll).

```html
<input
  disabled
  class="disabled:cursor-not-allowed disabled:bg-gray-50"
  x-data
  @mouseenter="$refs.tooltip.show()"
>
<div x-ref="tooltip" class="tooltip">
  Periode ini sudah terkunci.
  <a href="/revision-request">Ajukan unlock →</a>
</div>
```

Tooltip pada disabled element harus tetap accessible via keyboard — `tabindex="0"` pada wrapper, bukan pada input yang disabled.

---

**Status:** ✅ Layer 2 selesai
