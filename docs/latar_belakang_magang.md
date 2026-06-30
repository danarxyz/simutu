# Latar Belakang Masalah

Berdasarkan standar akreditasi nasional, setiap rumah sakit di Indonesia berkewajiban melakukan pengukuran dan pelaporan indikator mutu pelayanan secara berkala [1]. Evaluasi ini mencakup berbagai parameter klinis dan non-klinis, seperti akurasi identifikasi pasien, kepatuhan tenaga medis terhadap *clinical pathway*, hingga kedisiplinan mencuci tangan [2]. Data hasil pengukuran ini berfungsi sebagai *Key Performance Indicator* (KPI) manajerial utama untuk menentukan kebijakan strategis rumah sakit [3], [4]. Oleh sebab itu, pengumpulan data wajib dilakukan secara rutin sepanjang tahun oleh seluruh unit kerja [5].

Meskipun Rumah Sakit Prima Medika telah mengimplementasikan Sistem Informasi Manajemen Rumah Sakit (SIMRS) yang terbukti efektif menekan kesalahan administratif pada alur pelayanan pasien [7], pengelolaan data indikator mutu masih dilakukan secara manual di luar sistem tersebut. Kesenjangan ini terjadi akibat adanya perbedaan karakteristik operasional yang mendasar antara kedua modul. Platform SIMRS dirancang untuk pencatatan transaksi pasien harian secara individu, sedangkan data indikator mutu berfokus pada agregasi data berupa nilai pembilang (*numerator*) dan penyebut (*denominator*) lintas unit kerja. Karakteristik kamus indikator mutu juga sangat dinamis karena wajib menyesuaikan diri dengan pembaruan regulasi mutu nasional. Keterbatasan arsitektur SIMRS dalam mengakomodasi kamus yang dinamis ini menyebabkan pengelolaan mutu tidak dapat disatukan ke dalam platform pelayanan utama pasien. Kondisi tersebut selaras dengan studi Chain dan Hariyati yang mengemukakan bahwa penerapan teknologi informasi untuk pelaporan indikator mutu di rumah sakit Indonesia masih sangat terbatas [6].

Tinjauan terhadap studi terdahulu menunjukkan adanya dikotomi fokus penelitian terkait tata kelola mutu rumah sakit di Indonesia. Kelompok studi pertama cenderung berfokus pada analisis teoretis dan evaluasi kebijakan, seperti evaluasi capaian Indikator Nasional Mutu [1], [2], korelasi KPI terhadap mutu layanan [3], perumusan standar mutu [4], serta analisis strategi peningkatan mutu umum [5]. Meskipun studi analitis ini menghasilkan rekomendasi yang berharga, tidak ada implementasi infrastruktur teknologi informasi yang ditawarkan untuk mengelola datanya secara berkelanjutan. Di sisi lain, kelompok studi kedua berupaya mengembangkan sistem informasi mutu, namun dengan cakupan fungsionalitas yang sangat terbatas. Sebagai contoh, rancang bangun aplikasi pemantauan mutu rawat inap yang telah dikembangkan umumnya hanya mencakup variabel efisiensi tempat tidur (seperti BOR, ALOS, dan GDR) pada unit kerja tertentu saja [8]. Sementara itu, variabel korelasi mutu dengan kepuasan pasien [9] serta analisis komparasi antar-triwulan [10] tetap dikerjakan secara terpisah tanpa adanya integrasi sistem. Celah riset (*research gap*) yang teridentifikasi adalah belum adanya platform digital terintegrasi yang mampu mengelola seluruh siklus hidup data indikator mutu secara *end-to-end*—mulai dari modul kamus indikator dinamis, input harian lintas unit, validasi formula numerik, pemantauan kepatuhan pengisian, pelaporan kumulatif otomatis, pencatatan siklus PDSA, hingga dokumentasi buku mutu tahunan.

Permasalahan teoretis tersebut tecermin pada operasional Rumah Sakit Prima Medika, di mana pengumpulan data mutu masih bergantung pada lembar kerja Microsoft Excel terpisah di tiap unit. Data tersebut kemudian diserahkan kepada administrator mutu untuk direkapitulasi secara manual ke dalam buku besar fisik atau berkas rekapitulasi induk. Alur manual ini berpotensi menimbulkan beban administratif yang besar bagi petugas. Sebagaimana dikemukakan oleh Rosita dan Srirahayu, pencatatan manual membebani petugas dengan perhitungan berulang sehingga meningkatkan risiko laporan tidak lengkap dan terlambat diserahkan [8].

Tantangan administratif ini bertambah signifikan akibat dinamisnya regulasi nasional yang mengatur tentang Indikator Nasional Mutu (INM) dari Kementerian Kesehatan. Setiap kali regulasi mengalami pembaruan, administrator mutu wajib merestrukturisasi kamus indikator dan merancang ulang format lembar kerja Excel dari awal. Lebih lanjut, keterlambatan penginputan data harian oleh unit kerja berdampak langsung pada validitas data kumulatif yang menjadi bahan evaluasi berkala pelayanan rumah sakit [9], sehingga manajemen berisiko terlambat dalam mendeteksi dan mengintervensi penurunan mutu layanan yang terjadi di lapangan.

Untuk mengatasi tantangan operasional tersebut, penulis mengusulkan pengembangan solusi teknologi berupa Sistem Informasi Indikator Mutu Rumah Sakit Prima Medika yang dinamakan SIMUTU. Sistem ini dirancang sebagai platform mandiri (*stand-alone*) yang secara komprehensif mengelola seluruh siklus hidup data indikator mutu. Berbeda dari SIMRS yang berfokus pada transaksi pelayanan pasien, SIMUTU menitikberatkan fungsionalitasnya pada tata kelola mutu yang dinamis, meliputi otomatisasi validasi nilai pembilang dan penyebut, penyediaan kamus indikator adaptif, pemantauan kepatuhan pengisian harian unit, rekapitulasi data kumulatif, pencatatan program kerja perbaikan mutu berbasis siklus PDSA, hingga ekspor buku mutu tahunan secara otomatis. SIMUTU juga memfasilitasi analisis komparatif capaian mutu antar-triwulan guna menjamin keberlanjutan program keselamatan pasien rumah sakit [10].

Pemisahan platform SIMUTU dari platform SIMRS yang eksis bukan hanya sekadar keputusan arsitektur teknis, melainkan representasi dari kebutuhan fungsional yang spesifik di rumah sakit. Logika bisnis manajemen mutu memerlukan fitur di mana kamus indikator dapat dimodifikasi secara dinamis tanpa memerlukan perubahan kode program (*source code*). Selain itu, sistem memerlukan modul penjamin kualitas data (*data quality assurance*) berupa validasi input harian sebelum proses rekapitulasi, serta fitur riwayat perubahan data (*audit trail*) yang andal untuk verifikasi akreditasi. SIMUTU dirancang sebagai aplikasi web yang mengimplementasikan pembagian hak akses operasional (*Role-Based Access Control*), yang membagi fungsionalitas secara tegas untuk administrator mutu, petugas unit, kepala unit, dan direksi. Melalui implementasi SIMUTU, alur pencatatan manual yang rentan kesalahan di Rumah Sakit Prima Medika dapat dialihkan ke sistem terkomputerisasi yang terpusat, terstandar, dan dapat dipantau secara langsung (*real-time*), sekaligus menjembatani celah teknologi informasi yang belum terakomodasi dalam studi maupun infrastruktur sistem sebelumnya.

---

## 1.4 Urgensi Pemilihan Bidang Kompetensi

Pemilihan bidang kompetensi pengembangan aplikasi *full-stack* didasarkan pada relevansinya yang tinggi terhadap disiplin ilmu Teknologi Informasi, khususnya pada bidang rekayasa perangkat lunak dan desain arsitektur sistem berbasis web secara terpadu (*end-to-end*). Kompetensi ini memegang peranan krusial dalam membangun infrastruktur digital, serta memiliki kebutuhan yang luas di industri untuk mengelola seluruh siklus hidup pengembangan sistem informasi. Melalui kegiatan magang di Rumah Sakit Prima Medika, penulis mendapatkan kesempatan untuk mengaplikasikan dan mengembangkan kemampuan teknis di bidang *full-stack development*, yang mencakup desain antarmuka pengguna (*front-end*), pengembangan logika bisnis (*back-end*), integrasi basis data, hingga otomatisasi proses penyebaran (*deployment*) server. Pengalaman praktis tersebut diperoleh secara langsung melalui kontribusi aktif dalam perancangan dan pembangunan aplikasi SIMUTU untuk mendukung efektivitas penjaminan mutu rumah sakit.

---

## Rumusan Masalah

Berdasarkan latar belakang masalah yang telah diuraikan, rumusan masalah dalam laporan magang ini didefinisikan sebagai berikut:
1. Bagaimana merancang dan membangun SIMUTU sebagai sistem informasi mandiri yang mampu mengelola keseluruhan siklus data indikator mutu di Rumah Sakit Prima Medika, mulai dari pembaruan kamus indikator, entri data harian, validasi numerik, hingga penyusunan laporan kumulatif?
2. Bagaimana mendesain alur pengumpulan data harian lintas unit kerja yang efisien untuk meminimalkan keterlambatan pelaporan dan kesalahan entri data?
3. Bagaimana merancang struktur basis data dan modul kamus indikator yang adaptif agar administrator mutu dapat memodifikasi kategori dan parameter indikator secara mandiri tanpa melakukan perubahan pada kode program?
4. Bagaimana merancang dan menguji fungsionalitas pendukung operasional sistem untuk memastikan kepatuhan pengisian data harian unit, penerbitan dokumen resmi, dan responsivitas kinerja aplikasi saat diimplementasikan di lingkungan rumah sakit?

---

## Tujuan Magang

### Tujuan Umum
Secara umum, pelaksanaan program magang ini bertujuan untuk:
* Memperoleh pengalaman praktis dalam merancang, mengimplementasikan, dan menguji solusi teknologi informasi pada lingkungan operasional industri nyata, khususnya di sektor pelayanan kesehatan.
* Memberikan kontribusi nyata dalam modernisasi sistem pemantauan mutu pelayanan di Rumah Sakit Prima Medika untuk mendukung pemenuhan standar akreditasi rumah sakit.

### Tujuan Khusus
Secara khusus, tujuan dari rancang bangun aplikasi SIMUTU ini adalah:
* Membangun aplikasi Sistem Informasi Indikator Mutu Rumah Sakit Prima Medika berbasis web menggunakan bahasa pemrograman PHP dengan memanfaatkan *framework* Laravel, Filament, Livewire, serta sistem manajemen basis data PostgreSQL.
* Menerapkan pembagian wewenang operasional berbasis peran (*Role-Based Access Control*) melalui implementasi arsitektur *multi-panel* guna memisahkan akses fungsional antara administrator Komite Mutu, staf pengisi data unit (akses perangkat bergerak), kepala unit (akses perangkat desktop), dan jajaran direksi.
* Mengembangkan modul kamus indikator yang dinamis agar proses penyesuaian regulasi indikator mutu dapat dilakukan oleh administrator secara fleksibel tanpa memerlukan modifikasi pada kode program.
* Mengintegrasikan sistem pengingat otomatis dengan memanfaatkan WhatsApp Gateway melalui antarmuka pemrograman aplikasi Fonnte untuk meningkatkan kepatuhan pengisian data harian unit kerja.
* Mengintegrasikan mesin Gotenberg PDF Generator untuk memfasilitasi pencetakan dan ekspor laporan berkala ke dalam format berkas PDF resmi secara dinamis.
* Mengoptimalkan kecepatan pengolahan dan rekapitulasi data indikator mutu kumulatif melalui implementasi antrean pemrosesan data (*asynchronous queue*) dan mekanisme penyimpanan sementara (*caching*) menggunakan Redis.

---

## 1.5 Manfaat Magang

### 1.5.1 Bagi Mahasiswa
1. Memperoleh pengalaman kerja nyata secara langsung di lingkungan profesional dengan terlibat aktif dalam seluruh siklus pengembangan perangkat lunak berskala industri.
2. Meningkatkan kompetensi praktis dalam merancang dan mengembangkan aplikasi web terintegrasi berskala produksi menggunakan arsitektur *full-stack* berbasis Laravel.
3. Melatih kemampuan analisis kebutuhan sistem, pemecahan masalah operasional organisasi, serta koordinasi teknis antar-divisi dalam lingkungan kerja.
4. Memahami standar penerapan rekayasa perangkat lunak pada sektor teknologi kesehatan beserta batasan regulasi operasionalnya.

### 1.5.2 Bagi Perguruan Tinggi
1. Memperkuat kerja sama kemitraan strategis dengan institusi pelayanan kesehatan dalam penerapan solusi teknologi informasi berbasis kebutuhan riil.
2. Menyediakan materi studi kasus riil dan referensi akademis yang dapat dimanfaatkan oleh mahasiswa lain dalam pelaksanaan magang mandiri maupun tugas akhir terkait sistem informasi rumah sakit.
3. Memperoleh umpan balik untuk menyelaraskan kurikulum akademik perguruan tinggi dengan perkembangan kebutuhan kompetensi teknis di industri modern.

### 1.5.3 Bagi Rumah Sakit
1. Mengotomatisasi alur pemantauan mutu sehingga meminimalkan keterlambatan pelaporan dan beban administratif akibat pencatatan manual.
2. Memfasilitasi pemantauan pencapaian indikator mutu pelayanan secara terpadu dan *real-time* melalui dasbor digital terintegrasi.
3. Menyediakan platform sistem informasi yang fleksibel dan adaptif dalam menghadapi dinamika perubahan standar kamus mutu nasional secara berkala.

---

## Daftar Pustaka

[1] E. Fitriani, D. Afandi, H. Herniwanti, N. Rany, and D. Jepisah, "Penerapan Indikator Nasional Mutu (INM) untuk Peningkatan Mutu Pelayanan dalam Pencapaian Standar Akreditasi Rumah Sakit di RSUD Bangkinang," *Jurnal Kreativitas Pengabdian Kepada Masyarakat (PKM)*, vol. 7, no. 2, pp. 517–529, Feb. 2024, doi: 10.33024/jkpm.v7i2.12278.

[2] S. Anugrahsari, D. Darmadjaja, I. Rosalina, and H. Djasri, "Pencapaian Indikator Mutu Nasional di Rumah Sakit Pendidikan," *Journal of Hospital Accreditation*, vol. 3, no. 1, pp. 52–56, 2021.

[3] A. Dewi, A. Suparman Wijaya, F. Eka Sukardi, and Y. Jalan Lingkar Selatan, "HUBUNGAN MUTU, INDIKATOR KINERJA KUNCI, DAN KINERJA PELAYANAN RUMAH SAKIT (STUDI KASUS PADA RUMAH SAKIT AUMAKES) RELATIONSHIP QUALITY, KEY PERFORMANCE INDIKATOR (KPI), AND PERFORMANCE OF HOSPITAL SERVICES (CASE STUDY IN AUMAKES HOSPITALS)."

[4] R. Rosita and A. R. Tanastasya, "PENETAPAN MUTU RUMAH SAKIT BERDASARKAN INDIKATOR RAWAT INAP," 2019.

[5] E. Strategi et al., "Evaluation Of Quality Improvement And Patient Safety Strategies In Hospital X Yogyakarta," *Jurnal Ilmu Kesehatan Masyarakat Berkala*, vol. 5, no. 2, pp. 12–29, 2020.

[6] V. Chain and R. T. S. Hariyati, "Pelaporan Indikator Mutu Keperawatan dengan Penerapan Berbasis Teknologi dan Sistem Informasi," *Journal of Telenursing (JOTING)*, vol. 5, no. 1, pp. 1499–1507, Jun. 2023, doi: 10.31539/joting.v5i1.5014.

[7] I. Pusdikasari, "Hospital Management Information System (SIMRS) in Improving Service Quality at Ogan Ilir Regional Hospital," *JKMP (Jurnal Kebijakan dan Manajemen Publik)*, vol. 13, no. 1, pp. 65–70, Apr. 2025, doi: 10.21070/jkmp.v13i1.1786.

[8] R. Rosita and A. Srirahayu, "Monitoring Mutu Pelayanan Rawat Inap Berbasis Komputerisasi," *Window of Health: Jurnal Kesehatan*, vol. 3, no. 3, pp. 240–250, Jul. 2020.

[9] Cici Afriani, Asriwati Asriwati, and Indra Ginting, "Analisis Mutu Pelayanan Kesehatan Terhadap Kepuasan Pasien Di Rung Rawat Kelas III Rumah Sakit Duta Indah Jakarta," *Jurnal Ilmiah Kedokteran dan Kesehatan*, vol. 2, no. 3, pp. 85–98, Jul. 2023, doi: 10.55606/klinik.v2i3.1885.

[10] A. Adiwarna, K. Galih, L. Dewi, I. Bernarto, and U. P. Harapan, "COMPARATIVE ANALYSIS OF QUALITY INDICATOR ACHIEVEMENTS BETWEEN QUARTERS AND THE EFFECT OF OUTPATIENT SERVICE TIMELINESS, ELECTION SURGERY DELAY CONTROL, AND DOCTOR VISIT TIME COMPLIANCE ON CLINICAL PATHWAY COMPLIANCE AT HOSPITAL X," *COSTING: Journal of Economic, Business and Accounting*, vol. 9, no. 2, pp. 1886–1904, 2026.
