# Prompt Ikon & Logo PWA SIMUTU

Kumpulan prompt untuk generate ikon SIMUTU di ChatGPT (image generation). Prompt sengaja ditulis dalam bahasa Inggris karena hasil generator gambar lebih konsisten; penjelasan pemakaiannya dalam bahasa Indonesia.

## Kondisi sekarang

Ikon PWA saat ini (`public/images/icon-*.png`, `apple-touch-icon.png`) memakai logo bundar RS Prima Medika apa adanya. Masalahnya di layar HP:

- Teks melingkar ("PRIMA MEDIKA HOSPITAL", "Care With Quality...") tidak terbaca di ukuran ikon.
- Tidak langsung ketahuan ini aplikasi **indikator mutu**, terlihat seperti logo RS biasa.
- Warna hijau/biru/merah logo tidak nyambung dengan warna brand aplikasi (`#F3900F`).

## Arah desain

| Hal | Pegangan |
| --- | --- |
| Warna utama | Oranye brand `#F3900F`, oranye tua `#C4700A` untuk bayangan/aksen, krem `#F9F7F3`, putih |
| Warna aksen | Hijau `#16A34A` hanya untuk centang "tercapai" |
| Simbol inti | Papan klip (clipboard) + grafik batang naik + centang: "catat, ukur, tercapai" |
| Rasa | Manis, ramah, membulat, tapi tetap rapi dan profesional (bukan kartun, bukan mainan) |
| Hindari | Teks/huruf di dalam ikon, logo RS asli, salib merah, gradien pelangi, detail kecil yang hilang di 48px |

Catatan: DESIGN.md melarang gradien dan ilustrasi kartun untuk **UI aplikasi**. Untuk ikon, kita izinkan sedikit kelembutan (sudut membulat, bayangan halus 1 tingkat) supaya terasa "manis", tapi tetap flat.

## Cara pakai di ChatGPT

1. Generate **Prompt Master** dulu di satu chat sampai dapat hasil yang disukai.
2. Untuk prompt lain, tetap di chat yang sama, atau unggah hasil master lalu tambahkan kalimat: *"Use the attached icon as the exact style reference: same colors, same line weight, same corner roundness."*
3. Minta ulang dengan variasi kecil kalau perlu: *"same icon, make the bars thicker"*, *"same icon, simpler, fewer details"*.
4. ChatGPT biasanya menghasilkan 1024x1024. Ekspor ke ukuran final (lihat tabel di bawah) pakai Figma, Photoshop, atau https://realfavicongenerator.net.

---

## 1. Prompt Master: Ikon Aplikasi PWA

> Dipakai untuk `icon-512.png`, `icon-192.png`, dan sumber semua turunan.

```
Design a modern mobile app icon for "SIMUTU", a hospital quality-indicator app (staff record daily quality data, track targets, and report monthly).

Composition: a rounded-square (squircle) app icon filled with warm orange #F3900F. In the center, a soft, chunky white clipboard with rounded corners and a small rounded clip at the top in deep orange #C4700A. On the clipboard, three short vertical bars rising from left to right (cream #FBE3C2, light orange #F8B65A, orange #F3900F), and a small round green #16A34A badge with a white checkmark overlapping the top-right corner of the clipboard.

Style: sweet, friendly and approachable but clean and professional. Flat vector illustration, thick smooth shapes, generously rounded corners everywhere, one subtle soft shadow under the clipboard for gentle depth, no outlines thinner than the bars. Balanced and centered, the glyph takes about 60% of the canvas.

It must stay instantly readable at 48x48 pixels: bold silhouette, very few elements, high contrast between white glyph and orange background.

Do not include: any text or letters, hospital red cross, the hospital's existing round logo, gradients, glossy reflections, 3D realism, tiny details, photo elements, mockup frame or phone.

Output: 1024x1024 PNG, square, centered, solid background.
```

**Variasi cepat** (tambahkan di akhir prompt master kalau ingin alternatif):

- Lebih manis: `Make it a little cuter: softer, puffier shapes and a tiny rounded heart replacing the left bar.`
- Lebih "medis": `Add a small rounded white plus-sign badge instead of the green check, keep everything else the same.`
- Lebih minimal: `Remove the bars, keep only the clipboard with a large green check in the middle.`

---

## 2. Ikon Maskable (Android adaptive)

> Untuk `icon-maskable-512.png`. Android memotong ikon jadi lingkaran/squircle, jadi glyph harus aman di area tengah 80%.

```
Using the attached SIMUTU icon as the exact style reference, create a maskable Android adaptive icon version.

Background: full-bleed solid warm orange #F3900F covering the entire square canvas edge to edge, no rounded corners, no border.
Glyph: the same white clipboard with the three rising bars and green check badge, scaled down so the whole glyph fits inside the central circle of 60% of the canvas width, with plenty of empty orange space around it.

Flat vector, same colors, same roundness. No text. 1024x1024 PNG.
```

---

## 3. Ikon Monokrom (favicon, notifikasi, badge)

> Untuk `favicon-32.png`, `favicon.ico`, dan ikon badge notifikasi Android (harus 1 warna di latar transparan).

```
Using the attached SIMUTU icon as reference, create a simplified single-color glyph version for very small sizes (16 to 32 pixels).

Only the silhouette of the clipboard with three rising bars and a checkmark, merged into one bold solid white shape on a transparent background. Remove the shadow, remove the green color, remove fine details. Extra thick strokes, rounded corners, perfectly centered, pixel-friendly geometry.

No text. 1024x1024 PNG with transparent background.
```

Untuk favicon versi berwarna, ganti kalimat terakhir: `solid orange #F3900F rounded square background with the white glyph`.

---

## 4. Apple Touch Icon (iPhone/iPad)

> Untuk `apple-touch-icon.png` (180x180). iOS menambahkan sudut membulat sendiri, jadi jangan beri sudut di gambar.

```
Using the attached SIMUTU icon as the exact style reference, create an iOS home screen icon version.

Full-bleed square, solid warm orange #F3900F background reaching all four edges with sharp square corners (iOS will round them). The same white clipboard glyph with rising bars and green check badge, centered, occupying about 65% of the canvas. Flat, soft, same style. No text, no transparency. 1024x1024 PNG.
```

---

## 5. Ikon Shortcut PWA (tekan lama ikon di HP)

> Untuk `manifest.json` bagian `shortcuts`. Satu gaya, beda simbol. Generate satu per satu, atau minta sekaligus dalam satu grid lalu potong.

**Prompt dasar (ganti bagian `[SYMBOL]`):**

```
Using the attached SIMUTU icon as the style reference, create a matching small shortcut icon in the same family.

A rounded-square badge in cream #FBE3C2 with a bold, friendly white-and-orange glyph in the center: [SYMBOL].
Same chunky rounded shapes, same orange #F3900F and deep orange #C4700A, flat with one very soft shadow, readable at 48x48 pixels. No text. 1024x1024 PNG.
```

| Shortcut | Isi `[SYMBOL]` |
| --- | --- |
| Input Harian | `a rounded pencil writing on a small calendar page with one highlighted day` |
| Monitoring Pengisian | `a rounded checklist with three rows, the first two checked in green #16A34A and the last one empty` |
| Laporan | `a rounded document page with a small donut chart on it and a folded top-right corner` |
| Tindak Lanjut / PDSA | `four small rounded arrows forming a friendly circular loop around a tiny star` |
| Notifikasi WA | `a soft rounded speech bubble with a small bell inside` |

**Satu grid sekaligus (lebih cepat dan pasti seragam):**

```
Using the attached SIMUTU icon as the style reference, create a set of 5 matching shortcut icons arranged in one row on a plain white background, evenly spaced, each a cream #FBE3C2 rounded square with a chunky orange-and-white glyph:
1) pencil on a calendar page, 2) checklist with two green checks, 3) document with a donut chart, 4) circular loop of four arrows, 5) speech bubble with a bell.
Identical size, line weight, roundness and lighting across all five. Flat, sweet, professional. No text or labels.
```

---

## 6. Splash / Layar Pembuka & Login

> Opsional, untuk layar pembuka iOS atau ilustrasi di halaman login.

```
Using the attached SIMUTU icon as the style reference, create a calm, sweet splash illustration for a hospital quality app.

Warm cream #F9F7F3 background. In the center, the SIMUTU app icon slightly enlarged, surrounded by a few small floating rounded elements in soft orange and cream: a tiny heart, a small rising bar chart, a check badge, a calendar page, softly scattered with lots of breathing space.

Flat vector, gentle, friendly, uncluttered, professional. No text, no people, no hospital building. Portrait 1080x1920 PNG, all important elements inside the middle 60%.
```

---

## 7. Ilustrasi Empty State (tabel kosong)

> Untuk tampilan "Belum ada indikator", "Belum ada buku tahunan", "Tidak ada dokumen PDSA", dll. Kecil, lembut, tidak mengganggu.

**Prompt dasar (ganti `[SCENE]`):**

```
Using the attached SIMUTU icon as the style reference, create a small, sweet empty-state illustration for a web app table.

[SCENE]

Muted palette: cream #FBE3C2, soft orange #F8B65A, orange #F3900F, light gray #E5E7EB, one tiny touch of green #16A34A at most. Flat vector, rounded friendly shapes, very simple, lots of white space, transparent background. Calm and encouraging mood, not sad. No text. 1024x768 PNG.
```

| Konteks | Isi `[SCENE]` |
| --- | --- |
| Belum ada indikator | `An empty rounded clipboard with a small sparkle beside it, waiting to be filled.` |
| Belum ada buku tahunan | `A closed rounded book with a small orange bookmark and a tiny calendar tag.` |
| Tidak ada PDSA / ATL | `A small circular loop of arrows resting next to an empty folder.` |
| Semua sudah terisi (sukses) | `A clipboard with a big friendly green check and a few small confetti dots.` |
| Belum ada log / riwayat | `A small magnifying glass looking at an empty page with soft dotted lines.` |

---

## 8. Set Ikon Grup Navigasi (opsional)

> Filament sudah pakai Heroicons, jadi ini **tidak wajib**. Berguna kalau ingin ikon berwarna di halaman Beranda atau kartu menu.

```
Using the attached SIMUTU icon as the style reference, create a cohesive set of 8 small feature icons for a hospital quality app, arranged in a 4x2 grid on a plain white background, evenly spaced, no labels.

Each icon: a soft cream #FBE3C2 rounded square tile with a chunky orange #F3900F and white glyph, same stroke weight, same roundness, flat with one soft shadow.
Glyphs: 1) pencil on calendar (daily input), 2) checklist with checks (monitoring), 3) document with bar chart (reports), 4) open book (indicator dictionary), 5) loop of arrows (follow-up PDSA), 6) signature pen on a document (digital signature), 7) speech bubble with bell (WhatsApp notifications), 8) small gear (settings).

Sweet, friendly, professional, readable at 40x40 pixels. No text.
```

---

## Ukuran ekspor & tempat file

| File | Ukuran | Sumber prompt | Catatan |
| --- | --- | --- | --- |
| `public/images/icon-512.png` | 512x512 | #1 | `purpose: any` |
| `public/images/icon-192.png` | 192x192 | #1 | `purpose: any` |
| `public/images/icon-maskable-512.png` | 512x512 | #2 | `purpose: maskable`, cek di https://maskable.app |
| `public/images/apple-touch-icon.png` | 180x180 | #4 | tanpa transparansi |
| `public/images/favicon-32.png` | 32x32 | #3 (berwarna) | |
| `public/favicon.ico` | 16, 32, 48 | #3 (berwarna) | gabungkan multi-size |
| `public/images/shortcut-*.png` | 96x96 | #5 | tambahkan ke `shortcuts` di `manifest.json` |

Setelah file diganti, ubah nama file atau tambahkan query versi (mis. `icon-512.png?v=2`) supaya HP yang sudah install PWA ikut memperbarui ikon. Beberapa Android baru memperbarui ikon setelah PWA dibuka ulang beberapa kali atau di-install ulang.

## Checklist sebelum dipakai

- [ ] Terbaca jelas di 48x48 (kecilkan gambar, lihat dari jarak 1 meter).
- [ ] Tidak ada teks/huruf aneh hasil AI di dalam ikon.
- [ ] Maskable lolos di https://maskable.app (glyph tidak terpotong di bentuk lingkaran).
- [ ] Warna oranye cocok dengan `theme_color` `#F3900F` (status bar HP).
- [ ] Semua ikon turunan terlihat satu keluarga (warna, ketebalan, sudut).
