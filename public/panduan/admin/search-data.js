/*
 * Contoh pertanyaan untuk Panduan Admin. Bahasa sehari-hari
 * dan kata yang diabaikan ada di ../shared/search-lexicon.js.
 *
 * Cara memperbaiki pencarian yang meleset:
 * 1. Tambahkan kalimat pengguna ke `questions` pada bagian yang benar.
 * 2. Tambahkan kasus yang sama ke tests/search-cases.json.
 * 3. Jalankan: node tests/run-search-tests.cjs
 */
(function (root) {
  "use strict";

  const data = {
    questions: {
      "mulai": ["tugas admin apa saja", "apa yang harus dilakukan admin"],
      "urutan": ["setup awal simutu", "persiapan tahun baru", "urutan menyiapkan sistem", "mulai pakai simutu dari awal"],
      "jadwal": ["jadwal kerja admin", "kapan periode terkunci", "kapan tinjau atl"],
      "buku": ["cara aktifkan buku tahunan", "buat buku tahun baru", "tambah indikator ke buku", "petakan indikator ke unit", "matrix pemetaan", "salin dari buku lain", "kelola unit indikator"],
      "indikator": ["tambah indikator baru", "isi kamus indikator", "ubah target indikator", "numerator denominator indikator"],
      "unit": ["tambah unit baru", "aktifkan unit", "atur pic unit", "atur atasan langsung", "ganti kabid unit"],
      "pengguna": ["tambah pengguna", "buat akun operator", "reset password pengguna", "buka kunci akun", "nonaktifkan pengguna", "paksa ganti password", "ganti role pengguna"],
      "beranda": ["lihat beranda admin", "tindakan mendesak"],
      "monitoring": ["unit belum mengisi", "kirim pengingat wa", "kirim reminder", "buka periode unit", "koreksi data unit", "ubah angka harian unit"],
      "revisi": ["setujui buka periode", "unit minta buka periode", "tolak pengajuan revisi", "kunci kembali periode", "permintaan revisi"],
      "tinjau": ["tinjau analisa", "verifikasi atl", "kembalikan pdsa ke unit", "beri keputusan pdsa", "cetak pdf pdsa"],
      "laporan": ["ekspor laporan rs", "download laporan inm", "laporan imp rs", "ekspor excel", "grafik tren indikator", "tren per triwulan", "bandingkan dengan tahun lalu", "capaian dibanding target", "arti batang merah", "kurang poin dari target", "indikator belum ada data"],
      "ttd": ["atur penanda tangan", "tambah slot ttd", "ganti direktur penanda tangan", "tanda tangan verifikator", "antrian ttd admin", "tanda tangan atas nama"],
      "lainnya": ["log aktivitas", "figura mutu background", "kamus rs"],
      "pengaturan": ["ubah masa tenggang", "grace period", "banner pengumuman", "nomor wa admin", "kuota wa"],
      "wa-hubung": ["hubungkan whatsapp", "api key kaiwa", "ganti nomor pengirim wa", "alamat webhook"],
      "wa-status": ["status whatsapp", "pesan wa gagal", "kirim ulang wa", "cek koneksi wa"],
      "wa-aturan": ["ubah isi pesan wa", "atur notifikasi wa", "matikan notifikasi wa", "jam pengingat wa"],
      "k-unit-tidak-aktif": ["unit belum dapat diaktifkan", "unit tidak bisa aktif"],
      "k-buku-tidak-aktif": ["buku belum dapat diaktifkan", "buku tidak bisa aktif"],
      "k-tidak-bisa-lepas": ["indikator tidak bisa dihapus dari unit", "tidak bisa lepas pemetaan"],
      "k-pic-ganda": ["unit sudah memiliki penanggung jawab mutu", "pic dobel"],
      "k-indikator-tidak-muncul": ["indikator baru tidak muncul di unit", "indikator tidak tampil bulan lalu"],
      "k-slot-tidak-bisa-simpan": ["pejabat tidak ada di pilihan", "slot ttd tidak bisa disimpan"],
      "k-atasan-tertahan": ["laporan tertahan atasan langsung", "menunggu atasan langsung"],
      "k-atasan-tidak-bisa-ttd": ["kabid tidak bisa buka antrian ttd", "atasan tidak bisa tanda tangan"],
      "k-batas-ekspor": ["batas export tercapai"],
      "k-wa-perlu-dicek": ["whatsapp perlu dicek"],
      "k-wa-status-diam": ["status pesan queued", "status wa tidak berubah"],
      "k-wa-pengguna-tidak-terima": ["wa tidak sampai ke pic", "pic tidak menerima wa", "operator tidak dapat wa", "pengguna tidak dapat wa", "wa tidak sampai"],
      "k-akun": ["operator lupa password", "pic lupa password", "pengguna lupa password", "akun pengguna terkunci"],
      "k-admin-terkunci": ["salah password buka periode", "terlalu banyak percobaan"],
    },
  };

  if (typeof module !== "undefined" && module.exports) module.exports = data;
  else root.GUIDE_SEARCH_DATA = Object.assign({}, root.GUIDE_SEARCH_LEXICON, data);
})(typeof globalThis !== "undefined" ? globalThis : this);
