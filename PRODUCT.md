# Product

## Register

product

## Users

Staf operasional dan manajemen Rumah Sakit Prima Medika, empat peran:

- **Admin / Komite Mutu**: god-mode, kelola unit/user/indikator/buku tahunan, monitoring, audit.
- **Pengisi Data Unit** (operator, mobile): input harian numerator/denominator, kalender, backfill. Persona "gaptek" — tidak melek teknologi, tidak proaktif buka aplikasi tanpa diingatkan (WA adalah kanal notifikasi utama).
- **Penanggung Jawab Mutu Unit** (manajer/ka. ruangan, desktop): laporan unit, PDSA, figura mutu.
- **Manajemen / Direktur**: read-only, laporan RS dan export.

Konteks pakai: jam kerja RS, sering terburu-buru, banyak staf tidak familiar dengan aplikasi digital kompleks. Tugas utama: input data mutu harian tanpa error, memantau capaian, dan menghasilkan laporan/dokumen untuk akreditasi.

## Product Purpose

SIMUTU menggantikan proses manual Excel + folder sharing untuk pengelolaan indikator mutu rumah sakit: kamus indikator, pengumpulan data unit, monitoring capaian, pelaporan (PDF/Excel), dan figura mutu untuk akreditasi. Sukses berarti: data terkumpul tepat waktu, tanpa duplikasi, dengan audit trail penuh, dan staf non-teknis bisa menyelesaikan tugas tanpa training panjang.

## Brand Personality

**Tegas, efisien, terpercaya.** Bukan playful, bukan santai. Ini alat kepatuhan/akreditasi rumah sakit yang dipakai staf yang sedang bekerja, bukan menjelajah. Setiap elemen desain harus punya alasan aksi ("dashboard adalah halaman keputusan, bukan halaman informasi" — filosofi desain SIMUTU yang sudah ada). Warna brand oranye institusional (`#F3900F`, RS Prima Medika) dipakai konsisten sebagai identitas, bukan dekorasi.

## Anti-references

Hindari dua kutub sekaligus:

- **SaaS startup playful**: gradient text, emoji berlebihan, ilustrasi kartun/sketchy, copy santai, hero-metric template, glassmorphism dekoratif. SIMUTU bukan produk consumer.
- **Excel/legacy government tool**: table padat tanpa hierarki visual, warna sistem default (biru/abu Windows-style), form panjang tanpa guidance, tanpa state kosong/error yang jelas, kesan "aplikasi birokrasi jadul".

Target: terasa modern dan presisi, tapi tetap serius dan institusional.

## Design Principles

1. **Dashboard adalah halaman keputusan.** Setiap elemen harus menjawab "aksi apa yang diambil user setelah melihat ini?" — kalau tidak ada jawaban, elemen tidak boleh ada.
2. **Tuntun, jangan asumsikan melek teknologi.** User "gaptek" butuh microcopy eksplisit, guidance visual (warna > ukuran > posisi), first-visit hint, dan notifikasi proaktif (WA) — bukan UI yang mengasumsikan eksplorasi mandiri.
3. **Transparan tentang efek samping.** Toast/notifikasi harus jujur soal apa yang terjadi di balik layar (WA terkirim, periode dibuka, dll), bukan sekadar "berhasil".
4. **Kejelasan mengalahkan dekorasi.** Kontras tinggi, hierarki eksplisit, tidak ada shadow dekoratif di luar modal, tidak ada animasi di atas 250ms, skeleton bukan spinner.
5. **Konsisten dengan identitas institusi.** Warna brand oranye RS Prima Medika adalah identitas, dipakai konsisten (tombol primary, nav aktif, focus ring), bukan sekadar aksen.

## Accessibility & Inclusion

WCAG 2.1 AA wajib di seluruh aplikasi (checklist sudah ada di layer desain lama). Termasuk: kontras warna AA (brand color tidak dipakai sebagai teks kecil, hanya 2.9:1), `motion-safe:` prefix di semua animasi, keyboard navigation penuh, dan dukungan screen reader. Bahasa UI: Indonesia, tanpa em dash (tidak natural untuk pembaca non-teknis).
