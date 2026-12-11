/*
 * Contoh pertanyaan untuk Panduan Penanggung Jawab Unit. Bahasa sehari-hari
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
      "mulai": ["tugas pic apa saja", "apa yang harus dilakukan penanggung jawab", "tugas rutin bulanan"],
      "persiapan": ["unggah tanda tangan", "upload ttd", "baru jadi pic", "cara pasang tanda tangan digital", "ganti nomor wa pic"],
      "jadwal": ["jadwal validasi", "kapan harus validasi", "batas waktu validasi", "tanggal berapa periode terkunci", "kapan tugas analisa muncul"],
      "dasbor": ["lihat dasbor", "cek kelengkapan data unit", "indikator di bawah target"],
      "validasi": ["cara validasi data", "cara validasi pengisian", "tinjau data pengisi", "menyatakan data tidak valid", "tolak data pengisi", "nolak data operator", "tolak data operator", "setujui semua indikator", "finalisasi validasi", "ada pengajuan validasi"],
      "atl": ["cara isi analisa", "isi tugas analisa", "isi atl", "analisa indikator tidak tercapai", "penyebab tidak tercapai", "perbaiki analisa yang dikembalikan", "status ada masukan"],
      "pdsa": ["cara isi pdsa", "plan do study act", "kirim pdsa", "pdsa dikembalikan admin", "tugas pdsa triwulan"],
      "laporan": ["cara buat laporan unit", "ekspor laporan", "download laporan pdf", "laporan excel", "laporan triwulan", "laporan tahunan", "grafik tren indikator", "tren per triwulan", "bandingkan dengan tahun lalu", "capaian dibanding target", "arti batang merah", "kurang poin dari target", "indikator belum ada data"],
      "ttd-laporan": ["cara tanda tangan laporan", "tanda tangani dokumen", "ttd disusun oleh", "riwayat ekspor", "status dokumen siap unduh", "dokumen kadaluarsa"],
      "antrian": ["antrian ttd", "dokumen menunggu tanda tangan", "siapa yang belum tanda tangan"],
      "figura": ["figura mutu", "unduh figura", "cetak figura untuk akreditasi"],
      "lainnya": ["log aktivitas", "log whatsapp", "kamus indikator", "pengajuan buka periode", "isi data harian sebagai pic"],
      "pesan-wa": ["arti pesan wa", "dapat pesan whatsapp", "wa validasi diajukan", "wa data diubah admin", "wa periode dikunci"],
      "k-finalisasi-tidak-muncul": ["tombol finalisasi tidak muncul", "tidak bisa finalisasi", "belum semua indikator direview"],
      "k-catatan-wajib": ["catatan wajib diisi", "tidak valid tapi error catatan"],
      "k-jendela-terbuka": ["jendela tidak tertutup setelah tidak valid", "modal tidak menutup", "sudah klik tidak valid tapi masih terbuka"],
      "k-mapping-tidak-valid": ["mapping tidak valid untuk periode ini", "error mapping tidak valid"],
      "k-tolak-terlambat": ["pengisi tidak bisa perbaiki setelah ditolak", "sudah saya tolak tapi terkunci", "telat validasi"],
      "k-periode-tidak-ditemukan": ["periode tidak ditemukan"],
      "k-tampilkan-dulu": ["tampilkan laporan dulu", "filter belum lengkap", "tidak bisa ekspor"],
      "k-batas-ekspor": ["batas export tercapai", "terlalu banyak ekspor"],
      "k-ekspor-berjalan": ["export sedang diproses", "tunggu export sebelumnya"],
      "k-ekspor-gagal": ["ekspor gagal", "dokumen gagal dibuat", "ekspor ulang"],
      "k-password-salah": ["password salah saat tanda tangan", "tidak bisa tanda tangan password"],
      "k-dokumen-diproses": ["dokumen sedang diproses", "render ttd lama"],
      "k-atasan-kosong": ["menunggu atasan langsung", "atasan langsung kosong", "dokumen tidak selesai selesai", "disetujui oleh tidak ada nama"],
      "k-ttd-tanpa-gambar": ["pdf tidak ada gambar tanda tangan", "tanda tangan tidak muncul di pdf", "hanya nama tanpa ttd"],
      "k-hapus-filter": ["hapus semua filter error", "error saat hapus filter"],
      "k-tugas-kosong": ["tidak ada tugas analisa", "daftar analisa kosong"],
      "k-tidak-bisa-diedit": ["dokumen tidak dapat diubah", "pdsa tidak bisa diedit", "analisa tidak bisa diedit"],
      "k-belum-ada-perubahan": ["belum ada perubahan", "tidak bisa kirim ulang"],
      "k-masukan-tidak-tampil": ["catatan admin tidak terlihat", "masukan admin tidak muncul"],
      "k-akun": ["lupa password", "akun dikunci", "password sementara"],
    },
  };

  if (typeof module !== "undefined" && module.exports) module.exports = data;
  else root.GUIDE_SEARCH_DATA = Object.assign({}, root.GUIDE_SEARCH_LEXICON, data);
})(typeof globalThis !== "undefined" ? globalThis : this);
