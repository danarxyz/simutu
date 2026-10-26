# Memasang logo baru ke aplikasi

**Semua langkah di bawah ini sudah dikerjakan.** Dokumen ini disimpan sebagai rujukan kalau
ikon perlu dipasang ulang, atau dipasang di lingkungan lain.

Satu catatan yang berubah dari rencana awal: langkah 3 semula menambahkan dua baris `<link>`,
tapi panel Filament sudah memancarkan `<link rel="icon">` sendiri lewat `->favicon()`. Baris
PNG-nya mubazir dan sudah dibuang; yang terpasang hanya baris `.ico`.

---

## 1. Salin berkas

```bash
cp resources/brand/pwa/icon-192.png            public/images/icon-192.png
cp resources/brand/pwa/icon-512.png            public/images/icon-512.png
cp resources/brand/pwa/icon-maskable-512.png   public/images/icon-maskable-512.png
cp resources/brand/pwa/icon-maskable-192.png   public/images/icon-maskable-192.png
cp resources/brand/pwa/apple-touch-icon.png    public/images/apple-touch-icon.png
cp resources/brand/pwa/favicon-32.png          public/images/favicon-32.png
cp resources/brand/pwa/favicon-48.png          public/images/favicon-48.png
cp resources/brand/pwa/icon-badge-96.png       public/images/icon-badge-96.png
cp resources/brand/pwa/favicon.ico             public/favicon.ico
```

## 2. `public/manifest.json`

Ganti blok `icons` jadi:

```json
"icons": [
    { "src": "/images/icon-192.png", "sizes": "192x192", "type": "image/png", "purpose": "any" },
    { "src": "/images/icon-512.png", "sizes": "512x512", "type": "image/png", "purpose": "any" },
    { "src": "/images/icon-maskable-192.png", "sizes": "192x192", "type": "image/png", "purpose": "maskable" },
    { "src": "/images/icon-maskable-512.png", "sizes": "512x512", "type": "image/png", "purpose": "maskable" }
]
```

`theme_color` tetap `#F3900F` — ikon memang dirancang untuk cocok dengan warna status bar itu.

Bagian `shortcuts` saat ini memakai `icon-192.png` untuk semua pintasan. Itu boleh dibiarkan;
kalau nanti ingin ikon pintasan yang berbeda-beda, prompt generatornya sudah ada di
`docs/prompt-icon-pwa.md` bagian 5 (tapi palet dan radiusnya perlu disamakan dengan `PANDUAN.md` §2 dan §5).

## 3. `resources/views/components/pwa.blade.php`

Tambahkan satu baris di bawah `apple-touch-icon`:

```blade
<link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any">
```

Jangan tambahkan `<link rel="icon">` ke `favicon-32.png` di sini: panel sudah memancarkannya
lewat `->favicon()`, dan menambahkannya lagi membuat tiga deklarasi ikon di satu halaman.

## 4. `public/sw.js`

Baris 92–93 memakai ikon yang sama untuk notifikasi dan badge:

```js
icon: '/images/icon-192.png',
badge: '/images/icon-192.png',
```

Badge Android seharusnya **satu warna dengan latar transparan** — ikon berwarna akan tampil
sebagai kotak abu-abu penuh di status bar. Ganti baris badge jadi:

```js
badge: '/images/icon-badge-96.png',
```

Lalu naikkan `VERSION` di baris 1 (mis. `simutu-v4`). Dua alasan: `sw.js` ikut memprecache
`/images/icon-192.png`, jadi tanpa naik versi HP yang sudah memasang PWA tetap memakai ikon lama;
dan `AGENTS.md` memang mewajibkan menaikkan `VERSION` setiap handler `sw.js` berubah.

## 5. Panel Filament

`AdminPanelProvider.php:44` dan `UnitPanelProvider.php:39` memakai
`->favicon(asset('images/favicon-32.png'))`. Berkasnya sudah diganti di langkah 1,
jadi tidak ada perubahan kode di sini.

## 6. Setelah dipasang

- Jalankan `npm run build` kalau ada aset yang ikut berubah.
- Ikon PWA di HP yang **sudah** memasang aplikasi sering baru berganti setelah PWA dibuka ulang
  beberapa kali, atau setelah dipasang ulang. Itu perilaku Android, bukan kesalahan pemasangan.
- Uji ikon maskable di <https://maskable.app> — sudah saya uji untuk crop lingkaran, squircle,
  dan kotak membulat, dan ketiganya aman.
