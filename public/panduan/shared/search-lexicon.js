/*
 * Kosakata pencarian yang dipakai semua panduan: bahasa sehari-hari,
 * kata yang diabaikan, dan kata ingkar. Contoh pertanyaan per bagian
 * ada di search-data.js milik tiap panduan.
 */
(function (root) {
  "use strict";

  const lexicon = {
    // Bahasa sehari-hari dan sinonim, diseragamkan sebelum dicari.
    // Kiri: yang diketik pengguna. Kanan: kata yang dipakai di panduan.
    synonyms: {
      gak: "tidak", ga: "tidak", gk: "tidak", nggak: "tidak", ngga: "tidak", enggak: "tidak", engga: "tidak", tdk: "tidak", ndak: "tidak", g: "tidak",
      udah: "sudah", udh: "sudah", sdh: "sudah", dah: "sudah",
      blm: "belum", blum: "belum",
      gabisa: "tidak bisa", gbs: "tidak bisa", gbisa: "tidak bisa", bs: "bisa",
      ilang: "hilang", ngilang: "hilang",
      pw: "password", pass: "password", sandi: "password", katasandi: "password",
      hp: "nomor", no: "nomor", nomer: "nomor",
      wa: "whatsapp", watsap: "whatsapp", whatsap: "whatsapp", wasap: "whatsapp",
      klik: "ketuk", diklik: "ketuk", pencet: "ketuk", dipencet: "ketuk", tekan: "ketuk", ditekan: "ketuk", tap: "ketuk",
      save: "simpan", disave: "simpan", nyimpen: "simpan", nyimpan: "simpan",
      login: "masuk", signin: "masuk", logout: "keluar", signout: "keluar",
      eror: "error", erorr: "error",
      diem: "diam", benerin: "perbaiki", betulin: "perbaiki", ngedit: "ubah", edit: "ubah", ganti: "ubah",
      ngisi: "isi", input: "isi", diinput: "isi", nginput: "isi", entri: "isi",
      // "Masukkan angka" berarti mengisi, bukan login.
      masukkan: "isi", masukin: "isi",
      rekap: "rekapan", ngecek: "cek", check: "cek",
      kadaluarsa: "kedaluwarsa", kadaluwarsa: "kedaluwarsa", expired: "kedaluwarsa", diblokir: "dikunci", blokir: "kunci", ngapain: "lakukan",
      kmrn: "kemarin", kemaren: "kemarin",
      "0": "nol", nul: "nol",
      pic: "penanggung jawab",
    },

    // Kata yang tidak membantu membedakan bagian.
    stopwords: (
      "yang di ke dari dan atau saya aku sy gue gw kita kami kok tapi tp tadi pas sudah " +
      "ini itu ada apa kenapa knp gimana gmn bagaimana mau harus jadi aja saja dong nih sih " +
      "deh lagi lg yg dgn dengan untuk utk buat kan juga sama jika kalau kalo sebelum sesudah setelah " +
      "cara caranya langkah tolong minta bantu data aplikasi simutu app web nya lalu terus trus"
    ).split(/\s+/),

    // "tidak X" dan "belum X" digabung jadi satu makna: "tidak ada", "belum masuk".
    negations: ["tidak", "belum"],
  };

  if (typeof module !== "undefined" && module.exports) module.exports = lexicon;
  else root.GUIDE_SEARCH_LEXICON = lexicon;
})(typeof globalThis !== "undefined" ? globalThis : this);
