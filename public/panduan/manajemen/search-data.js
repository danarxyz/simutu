/*
 * Contoh pertanyaan untuk Panduan Manajemen. Bahasa sehari-hari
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
      "mulai": ["tugas manajemen", "apa yang harus dilakukan direktur"],
      "peran": ["peran direktur", "tugas kabid", "kotak mengetahui", "disetujui oleh siapa"],
      "persiapan": ["unggah tanda tangan", "upload ttd", "pasang tanda tangan digital", "ganti nomor wa"],
      "ttd": ["cara ttd", "cara tanda tangan", "cara tanda tangan laporan", "tanda tangani dokumen", "ada laporan baru", "antrian ttd", "notifikasi lonceng"],
      "dokumen": ["unduh laporan bertanda tangan", "download pdf", "riwayat ekspor"],
      "laporan": ["lihat capaian mutu", "laporan inm", "laporan unit", "arti tanda strip", "ekspor laporan", "grafik tren indikator", "tren per triwulan", "bandingkan dengan tahun lalu", "capaian dibanding target", "arti batang merah", "kurang poin dari target", "indikator belum ada data"],
      "lainnya": ["figura mutu", "baca analisa unit", "lihat pdsa"],
      "k-password-salah": ["password salah saat tanda tangan"],
      "k-tidak-berhak": ["tidak berhak menandatangani"],
      "k-sedang-diproses": ["dokumen sedang diproses"],
      "k-antrian-kosong": ["antrian ttd kosong", "laporan tidak muncul untuk ditandatangani"],
      "k-tanpa-gambar": ["pdf tanpa gambar tanda tangan"],
      "k-pesan-tidak-menahan": ["tidak menahan penyelesaian dokumen"],
      "k-tampilkan-dulu": ["tampilkan laporan dulu", "filter belum lengkap"],
      "k-ekspor-tidak-muncul": ["hasil ekspor tidak ada", "laporan yang saya ekspor hilang"],
      "k-batas-ekspor": ["batas export tercapai"],
      "k-belum-siap": ["sistem belum siap digunakan", "beranda admin belum siap"],
      "k-akun": ["lupa password", "akun dikunci"],
    },
  };

  if (typeof module !== "undefined" && module.exports) module.exports = data;
  else root.GUIDE_SEARCH_DATA = Object.assign({}, root.GUIDE_SEARCH_LEXICON, data);
})(typeof globalThis !== "undefined" ? globalThis : this);
