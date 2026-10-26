# Panduan Logo SIMUTU

Logo "Lewat Target": tiga capaian dan satu garis target; yang tercapai menembus garis.
Idenya satu kalimat — **mutu bukan soal naik, tapi soal melewati ambang.** Itu hal yang khas
dunia indikator mutu dan tidak dipakai aplikasi analitik biasa.

Semua berkas sumber ada di `svg/`. PNG siap pakai ada di `png/` dan `pwa/`.

---

## 1. Berkas dan kapan dipakai

| Berkas | Dipakai untuk |
| --- | --- |
| `svg/simutu-simbol.svg` | Simbol utama, dua warna, latar transparan. Ukuran 24 px ke atas. |
| `svg/simutu-simbol-kecil.svg` | Potongan khusus 16–24 px (favicon, ikon daftar). Batang lebih lebar, jarak lebih longgar. |
| `svg/simutu-simbol-mono.svg` | Satu warna gelap `#111827` — stempel, fotokopi, dokumen hitam putih. |
| `svg/simutu-simbol-kecil-mono.svg` | Potongan ukuran kecil versi satu warna, untuk stempel atau cetak hitam putih di bawah 24 px. |
| `svg/simutu-simbol-brand.svg` | Satu warna oranye brand, untuk latar yang sudah ramai warna. |
| `svg/simutu-simbol-putih.svg` | Versi dibalik untuk latar gelap. Batang sengaja ditipiskan 1,5 unit (lihat §5). |
| `svg/simutu-simbol-rapat.svg` | Sama dengan simbol utama tapi `viewBox` dirapatkan ke isi gambar, tanpa margin 40. Dipakai **di dalam aplikasi** (sidebar, login) supaya tinggi yang diminta CSS jadi tinggi mark. Inilah yang disalin ke `resources/views/components/simutu-mark.blade.php`. |
| `svg/simutu-simbol-rapat-putih.svg` | Versi rapat untuk latar gelap. |
| `svg/simutu-wordmark.svg` | Tulisan SIMUTU saja, tanpa simbol. |
| `svg/simutu-lockup-horizontal.svg` | Lockup utama: header, kop surat, tanda tangan email. |
| `svg/simutu-lockup-bertumpuk.svg` | Untuk ruang sempit dan tinggi: splash, kartu nama, spanduk portrait. |
| `svg/simutu-lockup-*-putih.svg` | Dua lockup di atas untuk latar gelap atau latar oranye brand. |
| `svg/simutu-ikon-tile.svg` | Ikon aplikasi PWA (`purpose: any`). |
| `svg/simutu-ikon-maskable.svg` | Ikon Android adaptive (`purpose: maskable`). |
| `svg/simutu-ikon-apple.svg` | `apple-touch-icon` — sudut sengaja tajam, iOS membulatkan sendiri. |
| `svg/simutu-favicon.svg` | Favicon berwarna, memakai potongan ukuran kecil. |
| `svg/simutu-badge.svg` | Badge notifikasi Android: satu warna putih, latar transparan. |

---

## 2. Warna

| Peran | Token | Hex |
| --- | --- | --- |
| Batang (massa) | `brand-500` | `#F3900F` |
| Garis target (aksen) | — (lihat catatan) | `#F15F11` |
| Batang di atas tile brand | `brand-200` | `#FFD7B5` |
| Latar tile terang | `brand-50` | `#FFF6EE` |
| Versi satu warna | `text-primary` | `#111827` |
| Versi dibalik | — | `#FFFFFF` |

**Kenapa aksennya di luar skala brand.** Skala brand di `DESIGN.md` hanya bergerak
naik-turun terang pada rona yang sama (63 derajat). Turun di rona itu menghasilkan coklat:
`brand-600` adalah `#C36200`, yang terbaca sebagai burnt sienna, bukan oranye. Versi pertama
logo ini memakainya dan hasilnya terlihat coklat. Aksen `#F15F11` dibuat dengan menggeser
**rona** ke arah merah (42 derajat) pada tingkat terang yang hampir sama, bukan dengan
menggelapkan. Itu cara dua warna bisa terpisah jelas tanpa salah satunya jadi coklat.

`#F15F11` adalah satu-satunya warna di kit ini yang tidak ada di `DESIGN.md`. Kalau suatu saat
Anda ingin logo sepenuhnya di dalam sistem, pilihannya hanya kembali ke `brand-600` yang coklat
itu, atau memakai versi satu warna (`simutu-simbol-brand.svg`).

Aksen ini jauh dari `danger-500` (`#dc2626`), jadi tidak akan tertukar dengan status
"Tidak Tercapai".

Hijau "Tercapai" (`#16a34a`) **tidak** dipakai di logo. Hijau itu warna status di dalam aplikasi;
kalau dipakai juga di logo, maknanya jadi kabur.

---

## 3. Ruang kosong dan ukuran minimum

**Ruang kosong** di sekeliling logo minimal **selebar satu batang** (40 unit pada kanvas 256,
atau 15,6% dari tinggi simbol). Tidak ada teks, garis, atau tepi gambar di dalam ruang itu.

| Bentuk | Ukuran minimum di layar | Ukuran minimum cetak |
| --- | --- | --- |
| Simbol utama | 24 px | 8 mm |
| Potongan ukuran kecil | 16 px | — |
| Lockup horizontal | lebar 110 px | lebar 28 mm |
| Lockup bertumpuk | lebar 90 px | lebar 22 mm |

Di bawah 24 px, **ganti** ke `simutu-simbol-kecil.svg`. Jangan sekadar mengecilkan simbol utama:
jarak antarbatangnya menutup dan grafiknya jadi gumpalan.

---

## 4. Latar yang boleh

- Putih, `#F9F7F3` (page-bg), dan `#FFF6EE` → pakai versi dua warna.
- Oranye brand `#F3900F` → pakai versi putih.
- Gelap (`#111827` ke bawah) → pakai versi putih.
- Foto atau latar ramai → pakai `simutu-ikon-tile.svg` supaya logo punya alasnya sendiri.

---

## 5. Konstruksi

Kanvas 256 x 256. Isi gambar menempati kotak 30–226 mendatar dan 40–216 menurun,
jadi margin 40 di keempat sisi.

- Batang: lebar **40**, jarak **22**, sudut **r = 10**, dasar rata di **y = 216**.
- Tinggi batang: **72 / 140 / 176**.
- Garis target: tebal **20**, ujung bulat, di **y = 112**, dari x 40 sampai 216 — menonjol **16** di luar batang di kedua sisi.
- Semua sudut memakai **satu radius: 10** — sama dengan radius ujung bulat garis (20 ÷ 2).
- Di lockup horizontal, **tinggi huruf berhenti tepat di tepi bawah garis target** (y = 122) dan
  **garis dasar huruf sejajar dasar batang** (y = 216). Itu yang mengikat simbol dan tulisan.
- Versi putih ditipiskan 0,75 unit per sisi karena warna terang di atas gelap terlihat lebih gemuk
  daripada ukuran sebenarnya (efek iradiasi).

Dua batang kanan menembus garis, satu batang kiri di bawahnya. Itu bukan hiasan: itu
pernyataan bahwa capaian diukur terhadap ambang, bukan terhadap bulan lalu.

**Catatan versi satu warna:** di versi mono, garis target menyatu dengan batang yang ditembusnya.
Itu memang diterima — yang tersisa tetap terbaca sebagai grafik dengan garis acuan.

---

## 6. Yang tidak boleh

- Mengganti warna di luar tabel §2.
- Memberi bayangan, gradien, atau efek timbul. `DESIGN.md` melarang gradien dan membatasi
  bayangan hanya untuk modal; logo ikut aturan yang sama.
- Memutar, memiringkan, atau meregangkan tidak proporsional.
- Mengubah jarak antara simbol dan tulisan, atau menyusun ulang lockup sendiri.
- Memakai simbol utama di bawah 24 px.
- Mengganti font wordmark, atau mengetik ulang "SIMUTU" dengan font lain.
- Menaruh versi dua warna di atas latar oranye brand.
- Menambahkan tulisan lain ke dalam lockup (mis. nama unit) — buat teks terpisah di luar ruang kosong.

---

## 7. Huruf

Wordmark memakai **Plus Jakarta Sans 800**, sudah diubah jadi kurva (tidak ada `<text>` di berkas
akhir), tracking +6 unit pada tinggi huruf 120. Font itu sudah ada di repo
(`public/panduan/shared/fonts/plus-jakarta-sans-latin-variable.woff2`) dan berlisensi SIL OFL,
yang mengizinkan pemakaian untuk logo.

Perlu diketahui: font antarmuka aplikasi adalah **Inter** (`DESIGN.md` §3), bukan Plus Jakarta Sans.
Perbedaan itu disengaja — logo tidak harus memakai font antarmuka — tapi kalau Anda ingin
keduanya sama, wordmark bisa dibangun ulang dengan Inter 800 memakai skrip yang sama.

---

## 8. Memasang di aplikasi

**Sudah terpasang.** Ikon PWA, favicon, apple-touch-icon, dan badge notifikasi di `public/`
sudah memakai kit ini. Di dalam aplikasi, simbol dipakai lewat komponen
`<x-simutu-mark />` di sidebar kedua panel dan di halaman login. Logo klien di halaman SSO
portal SDM juga sudah diganti (berkasnya ada di repo `sistem-sdm`, lihat §10).

`pemasangan.md` menyimpan langkah-langkahnya sebagai rujukan kalau nanti perlu diulang.

**Logo RS Prima Medika tetap dipakai** di halaman error (403/404/500), `sdm-no-access`, dan kop
PDF laporan. Itu identitas rumah sakit, bukan identitas aplikasi, jadi jangan diganti simbol ini.

---

## 9. Hal yang belum selesai

- **Merek dagang belum dicek.** Saya tidak bisa menjamin logo ini bebas dari merek terdaftar.
  Perlu penelusuran di PDKI/DJKI dan pencarian gambar terbalik sebelum dipakai resmi.
- **Dua oranye di proyek ini berbeda sedikit.** `manifest.json` memakai `#F3900F`, sedangkan
  `resources/css/filament/*/theme.css` menulis `--color-brand-500: oklch(0.683 0.170 63.055)`
  yang sebenarnya jatuh di sekitar `#E07C00` — lebih gelap dari komentar `/* #F3900F */` di
  sebelahnya. Logo ini dijangkar pada `#F3900F`. Sebaiknya salah satu diselaraskan.
- **Papan presentasi** (`papan-presentasi.html`) memakai nama dan akun contoh di bagian kartu nama
  dan profil sosial. Itu bawaan templat, bukan data sungguhan.

---

## 10. Logo di portal SDM (repo lain)

Halaman SSO portal karyawan menampilkan logo aplikasi yang sedang meminta pegawai masuk.
Portal mencari berkas `public/frontend/assets/img/sso/{nama-klien}.svg` di repo **`sistem-sdm`**;
kalau tidak ketemu, ia jatuh ke huruf pertama nama aplikasi di kotak gelap.

Nama klien SIMUTU di registry SDM adalah `simutu`, jadi berkasnya
`sistem-sdm/public/frontend/assets/img/sso/simutu.svg` — isinya salinan
`svg/simutu-ikon-tile.svg`, sengaja sama persis dengan ikon di layar HP supaya pegawai
mengenali kotak oranye yang sama.

Kalau logo diubah, berkas itu **harus disalin ulang secara manual** dan di-commit di repo
`sistem-sdm`; tidak ada proses yang menyinkronkannya otomatis.
