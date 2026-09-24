/*
 * Contoh pertanyaan untuk Panduan Pengisi Data. Bahasa sehari-hari dan kata
 * yang diabaikan ada di ../shared/search-lexicon.js (dipakai semua panduan).
 *
 * Cara memperbaiki pencarian yang meleset:
 * 1. Tambahkan kalimat pengguna ke `questions` pada bagian yang benar,
 *    persis seperti yang mereka ketik (boleh bahasa sehari-hari).
 * 2. Tambahkan kasus yang sama ke tests/search-cases.json.
 * 3. Jalankan: node tests/run-search-tests.cjs
 *
 * Kunci pada `questions` adalah id bagian di index.html
 * (section id="..." atau details id="k-...").
 */
(function (root) {
  "use strict";

  const data = {
    // Contoh pertanyaan per bagian. Semakin banyak variasi nyata, semakin akurat.
    questions: {
      "mulai": [
        "gimana caranya mengisi data",
        "cara input data harian",
        "urutan kerja isi mutu harian",
        "baru pertama kali pakai mulai dari mana",
        "langkah langkah isi indikator tiap hari",
      ],
      "masuk": [
        "gimana cara login",
        "cara masuk aplikasi",
        "tidak bisa login",
        "username atau password salah",
      ],
      "tanggal": [
        "cara pilih tanggal",
        "isi untuk tanggal kemarin",
        "mau isi hari lain",
        "tanggal tidak bisa dipilih",
        "kalender tanggal abu abu",
      ],
      "indikator": [
        "cara pilih indikator",
        "indikator tidak muncul",
        "daftar indikator kosong",
        "indikator unit saya tidak ada",
        "bedanya sudah diisi dan belum diisi",
      ],
      "nd": [
        "cara isi n dan d",
        "cara isi angka pembilang penyebut",
        "apa itu numerator denumerator",
        "cara hitung persen capaian",
        "angka mana yang dimasukkan",
      ],
      "tanpa-pasien": [
        "hari ini tidak ada pasien",
        "pasien kosong isi apa",
        "tidak ada pasien isi nol",
        "hari libur tidak ada kasus",
      ],
      "simpan": [
        "cara simpan data",
        "bedanya simpan dan simpan lanjut",
        "tombol simpan ada di mana",
        "sudah isi lalu apa",
      ],
      "rekapan": [
        "cara cek data yang sudah diisi",
        "lihat hasil isian bulan ini",
        "cek rekap harian",
        "lihat capaian bulan lalu",
      ],
      "validasi": [
        "cara ajukan validasi",
        "kirim data bulan lalu ke pic",
        "validasi ditolak",
        "tombol ajukan validasi tidak ada",
        "status menunggu validasi",
      ],
      "terkunci": [
        "mau perbaiki data bulan lalu",
        "salah isi bulan kemarin",
        "periode terkunci cara buka",
        "ajukan buka periode",
        "tidak bisa edit data lama",
      ],
      "kendala": [
        "aplikasi error",
        "ada masalah",
        "gagal terus",
      ],
      "kamus-menu": [
        "buka kamus indikator",
        "lihat profil indikator",
        "kamus ada di mana",
        "arti indikator",
        "definisi indikator",
        "kriteria indikator apa saja",
        "bingung maksud indikator"
      ],
      "whatsapp": [
        "wa tidak masuk",
        "tidak dapat pesan whatsapp",
        "riwayat pesan wa",
        "pengingat wa tidak datang",
        "cek notifikasi",
        "ikon lonceng",
        "pemberitahuan baru"
      ],
      "profil": [
        "ganti nomor hp",
        "nomor wa salah",
        "ubah nomor whatsapp",
        "lihat profil akun",
        "cara logout",
        "keluar dari akun",
        "ganti akun"
      ],
      "cek": [
        "cek sebelum selesai",
        "daftar periksa",
        "sudah benar belum",
      ],
      "pertama-kali": [
        "pertama kali login",
        "baru dapat akun",
        "password sementara",
        "disuruh ganti password",
        "halaman ganti password muncul",
        "akun baru belum punya password",
        "cara ganti password sendiri",
        "password dari admin",
      ],
      "batas-waktu": [
        "sampai kapan bisa isi",
        "batas waktu pengisian",
        "tanggal berapa terkunci",
        "kapan periode dikunci",
        "telat isi data bulan lalu",
        "masa tenggang",
      ],
      "pesan-wa": [
        "dapat pesan wa dari simutu",
        "arti pesan whatsapp",
        "wa validasi ditolak",
        "dapat wa password sementara",
        "pesan wa harus ngapain",
      ],
      "k-lupa-password": [
        "lupa password",
        "lupa kata sandi",
        "password lupa gimana",
        "reset password",
      ],
      "k-dikunci-sementara": [
        "akun dikunci sementara",
        "terlalu banyak percobaan gagal",
        "salah password berkali kali",
      ],
      "k-dikunci": [
        "akun anda dikunci",
        "akun diblokir",
      ],
      "k-password-kedaluwarsa": [
        "password sementara sudah tidak berlaku",
        "password sementara kadaluarsa",
      ],
      "k-diubah-admin": [
        "data saya diubah orang",
        "angka berubah padahal tidak saya ubah",
        "siapa yang ganti data saya",
      ],
      "k-unit-kosong": [
        "unit ini belum memiliki indikator",
        "belum dikonfigurasi",
        "kalender tidak bisa dipakai unit baru",
        "tidak ada indikator sama sekali di unit saya",
      ],
      "k-rekapan-kosong": [
        "rekapan kosong belum ada indikator aktif",
        "rekapan tidak ada isinya",
      ],
      "k-sudah-divalidasi": [
        "pengisian sudah divalidasi",
        "tidak bisa ubah data yang sudah valid",
        "mau koreksi data yang sudah divalidasi",
      ],
      "k-kemarin-kosong": [
        "kemarin masih kosong",
        "lupa isi kemarin",
        "muncul peringatan kemarin kosong",
      ],
      "k-penyebut-nol": [
        "penyebut tidak boleh nol",
        "d nol tapi n diisi",
        "denumerator nol error",
        "d 0 tidak bisa simpan",
      ],
      "k-pulihkan": [
        "perubahan belum disimpan",
        "pulihkan isian",
        "buang isian",
        "tadi sudah ngetik tapi hp mati",
        "isian hilang karena halaman tertutup",
      ],
      "k-wa-validasi": [
        "nomor tidak terdaftar di whatsapp",
        "unit belum memiliki penanggung jawab",
        "wa ke pic gagal setelah ajukan validasi",
        "nomor wa penerima belum diisi",
      ],
      "k-simpan-nonaktif": [
        "tombol simpan tidak bisa diklik",
        "tombol simpan abu abu",
        "tidak bisa pencet simpan",
        "tombol simpan mati",
      ],
      "k-n-lebih-d": [
        "angka merah tidak bisa simpan",
        "pembilang tidak boleh melebihi penyebut",
        "n lebih besar dari d",
        "muncul pesan error merah",
      ],
      "k-data-berubah": [
        "data berubah sendiri",
        "muncul pesan data sudah berubah",
        "diisi di dua hp",
      ],
      "k-terkunci": [
        "tanggal terkunci tidak bisa isi",
        "muncul tulisan periode terkunci",
        "gembok di tanggal",
      ],
      "k-disiapkan": [
        "periode input sedang disiapkan",
        "belum bisa isi bulan baru",
        "tulisan sedang disiapkan terus",
      ],
      "k-tidak-di-rekapan": [
        "sudah diisi tapi data tidak ada",
        "tadi sudah isi tapi dicek kosong",
        "data hilang",
        "data tidak muncul di rekapan",
        "data belum masuk",
      ],
      "k-tanpa-pesan": [
        "sudah klik simpan tapi diam saja",
        "tidak ada pesan setelah simpan",
        "loading terus",
        "sinyal jelek tidak tersimpan",
      ],
    },

  };

  if (typeof module !== "undefined" && module.exports) module.exports = data;
  else root.GUIDE_SEARCH_DATA = Object.assign({}, root.GUIDE_SEARCH_LEXICON, data);
})(typeof globalThis !== "undefined" ? globalThis : this);
