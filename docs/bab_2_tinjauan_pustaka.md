# Bab II Tinjauan Pustaka

## 2.1 Bidang Kompetensi Sistem Informasi & Pengukuran Mutu Kesehatan
Dalam kegiatan magang mandiri ini, salah satu fokus kompetensi utama yang dikaji adalah penerapan teknologi informasi pada manajemen mutu pelayanan kesehatan. Berikut adalah literatur yang relevan dengan regulasi, konsep, dan metodologi pengukuran mutu rumah sakit:

### 2.1.1 Sistem Informasi Manajemen Rumah Sakit (SIMRS)
Sistem Informasi Manajemen Rumah Sakit (SIMRS) adalah sistem informasi terintegrasi yang digunakan untuk mendukung pengelolaan layanan klinis, administratif, dan operasional rumah sakit. Sistem ini menghubungkan data antarunit sehingga pencatatan dan pertukaran informasi menjadi lebih terkoordinasi [7]. Meskipun banyak rumah sakit telah mengoperasikan SIMRS, cakupannya umumnya berfokus pada alur transaksi layanan seperti pendaftaran pasien, farmasi, dan billing. Pemantauan indikator mutu secara periodik, termasuk pencatatan data harian per unit, agregasi capaian, dan dokumentasi tindak lanjut, seringkali belum tercakup secara memadai dalam sistem tersebut [8]. Hal ini yang melatarbelakangi pengembangan sistem SIMUTU sebagai aplikasi mandiri yang berdiri terpisah dari SIMRS yang ada, dengan fokus khusus pada pengelolaan data mutu pelayanan rumah sakit.

### 2.1.2 Unit Kerja Rumah Sakit
Rumah sakit adalah organisasi pelayanan kesehatan yang kompleks dan terbagi menjadi berbagai unit kerja fungsional. Unit-unit ini dikelompokkan menjadi unit pelayanan klinis (seperti Instalasi Gawat Darurat, Rawat Inap, Unit Perawatan Intensif, dan Kamar Operasi) serta unit penunjang dan administratif (seperti Farmasi, Laboratorium, Rekam Medis, dan Keuangan) [7]. Setiap unit kerja memiliki karakteristik pelayanan, alur kerja, dan risiko keselamatan pasien yang berbeda-beda. Oleh karena itu, pengumpulan data mutu pelayanan kesehatan harus dilakukan secara spesifik dan terdesentralisasi di masing-masing unit kerja untuk memotret kinerja pelayanan secara akurat sebelum diakumulasikan ke tingkat rumah sakit [14].

### 2.1.3 Indikator Mutu Rumah Sakit
Indikator mutu rumah sakit merupakan ukuran kuantitatif yang digunakan untuk menilai pencapaian standar pelayanan dan keselamatan pasien. Indikator ini dibagi ke dalam beberapa tingkatan: Indikator Nasional Mutu (INM), Indikator Mutu Prioritas Rumah Sakit (IMP-RS), Indikator Mutu Prioritas Unit (IMP-Unit), dan Indikator Mutu Unit (IM-Unit) [1]. Hierarki ini bukan sekadar klasifikasi administratif; dari sisi teknis, perbedaan cakupannya menentukan bagaimana data harus diagregasi dan pada level mana laporan harus ditampilkan. Pengelolaan dan pelaporan indikator mutu yang terdigitalisasi terbukti mempercepat proses rekapitulasi dan meningkatkan akurasi data dibandingkan pencatatan manual [6]. Dalam penelitian ini, hierarki tersebut diimplementasikan ke dalam struktur relasi basis data agar target tiap unit dapat dikonfigurasi ulang setiap tahunnya tanpa mengubah skema sistem.

### 2.1.4 Buku Pedoman Profil Indikator Mutu
Untuk memastikan kejelasan dan standarisasi dalam pengukuran mutu, setiap indikator harus didokumentasikan dalam sebuah pedoman resmi yang disebut **Buku Pedoman Profil Indikator Mutu** (atau Kamus Indikator Mutu) [14]. Buku ini disahkan melalui Peraturan Direktur Rumah Sakit dan menjadi acuan tunggal bagi seluruh unit kerja dalam melakukan pengukuran. Setiap indikator di dalam buku pedoman ini wajib memuat detail profil lengkap (metadata), seperti judul, dimensi mutu, definisi operasional, formula, hingga metodologi pengambilan sampel [3]. Dalam arsitektur sistem informasi, buku pedoman tahunan ini perlu dimodelkan sebagai dokumen templat (*snapshot*) agar perubahan definisi indikator di masa depan tidak merusak keabsahan data laporan historis tahun-tahun sebelumnya yang telah dikunci.

### 2.1.5 Komponen Formula Mutu (Numerator, Denominator, Inklusi, dan Eksklusi)
Dalam pengukuran indikator mutu, setiap indikator harus didefinisikan secara operasional melalui formulasi matematika yang jelas untuk menghindari bias interpretasi data [3]. Komponen formulasi tersebut meliputi:
1.  **Numerator (Pembilang)**: Besaran nilai yang menunjukkan kejadian atau objek yang diukur sesuai dengan target indikator mutu (kejadian yang diharapkan terjadi atau dihindari).
2.  **Denominator (Penyebut)**: Besaran nilai yang menunjukkan seluruh populasi atau peluang terjadinya peristiwa yang menjadi objek pengukuran (populasi berisiko).
3.  **Kriteria Inklusi**: Karakteristik subjek atau data yang memenuhi syarat untuk dimasukkan ke dalam populasi pengukuran indikator mutu.
4.  **Kriteria Eksklusi**: Karakteristik subjek atau data yang harus dikeluarkan dari populasi pengukuran karena faktor pengganggu (*confounding*) yang dapat mendistorsi hasil pengukuran.

Formulasi capaian dihitung dengan membagi total pembilang dengan total penyebut dalam kurun waktu tertentu, kemudian dikalikan konstanta pengukur (umumnya persentase) [9]. Standardisasi komponen ini penting sebagai dasar dalam merancang aturan validasi input pada basis data sistem informasi agar tidak terjadi kesalahan aritmatika (seperti pembilang melebihi penyebut).

### 2.1.6 Validasi Data Mutu Pelayanan Kesehatan
Validasi data mutu merupakan proses pembuktian kebenaran data hasil pengukuran menggunakan metode tertentu guna memastikan bahwa data yang dilaporkan akurat, konsisten, dan dapat diandalkan (*reliable*) [14]. Berdasarkan regulasi Kementerian Kesehatan, sebelum data mutu dipublikasikan atau dilaporkan ke tingkat pimpinan, data tersebut harus melalui tahapan validasi internal oleh pihak kedua (validator) yang independen dari petugas pengumpul data pertama [1]. 
Secara akademis, validasi data mutu bertujuan untuk mengukur tingkat kecocokan data (*concordance rate*) menggunakan sampel acak. Jika hasil validasi menunjukkan tingkat kecocokan di atas 90%, maka data dianggap valid dan siap dilaporkan. Apabila data tidak valid, maka harus dilakukan penelusuran ulang terhadap sumber data awal. Konsep ini mendasari perancangan alur kerja persetujuan berjenjang (*multi-tier approval*), penguncian data otomatis (*auto-lock*), dan mekanisme pengajuan koreksi data (*revision request*) pada sistem pelaporan digital.

### 2.1.7 Pengguna Sistem Informasi Kesehatan (User)
Pengguna (*user*) sistem informasi kesehatan adalah sumber daya manusia yang berinteraksi langsung dengan sistem untuk menjalankan fungsi administratif maupun klinis. Dalam konteks sistem informasi pemantauan mutu, peran pengguna harus dipisahkan secara tegas (*separation of duty*) guna menjamin objektivitas dan kredibilitas data pelaporan [14]. Peran tersebut terbagi menjadi petugas pengumpul data harian (operator unit), penanggung jawab validasi dan analisis (validator/kepala unit kerja), pengelola konfigurasi sistem (administrator komite mutu), serta penerima laporan eksekutif (direktur). Pembagian wewenang ini diatur melalui hak akses sistem untuk menghindari konflik kepentingan di mana pengumpul data tidak diperkenankan memvalidasi datanya sendiri tanpa persetujuan berjenjang.

### 2.1.8 Siklus Plan-Do-Study-Act (PDSA)
*Plan-Do-Study-Act* (PDSA) adalah siklus perbaikan berkelanjutan yang terdiri dari empat tahap berurutan: merencanakan (*plan*), melaksanakan (*do*), mempelajari hasil (*study*), dan menetapkan tindakan lanjutan (*act*) [5]. Di lingkungan rumah sakit, siklus ini dipakai untuk merespons capaian indikator yang tidak memenuhi target, bukan hanya sebagai dokumentasi, melainkan sebagai instrumen evaluasi yang mengharuskan unit kerja menyusun rencana konkret. Pada sistem yang dikembangkan, fitur PDSA dirancang terintegrasi langsung dengan tampilan laporan capaian, sehingga petugas tidak perlu berpindah antarmuka untuk mulai mendokumentasikan tindak lanjut.

---

## 2.2 Bidang Kompetensi Rekayasa Perangkat Lunak & Pengembangan Web
Bidang kompetensi kedua yang dikaji dalam kegiatan magang ini adalah perancangan, pengembangan, dan pengujian perangkat lunak berbasis web. Berikut adalah literatur mengenai metodologi rekayasa perangkat lunak dan teknologi web yang digunakan:

### 2.2.1 Metode Pengembangan Perangkat Lunak (Waterfall SDLC)
Metode pengembangan perangkat lunak yang digunakan dalam proyek ini adalah *Software Development Life Cycle* (SDLC) model air terjun (*Waterfall*). Model ini merupakan pendekatan pengembangan perangkat lunak secara sekuensial dan sistematis, dimulai dari tingkat analisis kebutuhan sistem, desain arsitektur dan antarmuka, penulisan kode program (*coding*), pengujian sistem (*testing*), hingga tahap pemeliharaan (*maintenance*) [15].
Kelebihan utama model *Waterfall* adalah strukturnya yang teratur dan terdokumentasi dengan baik, sehingga sangat cocok untuk pengembangan sistem dengan spesifikasi kebutuhan yang telah didefinisikan secara jelas sejak awal proyek [15]. Pada pengembangan SIMUTU, tahapan ini tecermin dari penyusunan dokumen kebutuhan (*Product Requirement Document*), perancangan diagram basis data (*Entity Relationship Diagram*), implementasi berbasis Laravel, hingga pengujian fungsionalitas menggunakan unit test.

### 2.2.2 Pola Arsitektur Model-View-Controller (MVC)
*Model-View-Controller* (MVC) adalah pola arsitektur perangkat lunak yang memisahkan tiga tanggung jawab utama: pengolahan data (*Model*), antarmuka pengguna (*View*), dan logika alur aplikasi (*Controller*). Tujuan pemisahan ini agar masing-masing bagian dapat dikembangkan dan diuji secara independen. Dalam ekosistem Laravel yang digunakan pada penelitian ini, komponen *Model* bertugas berinteraksi dengan basis data PostgreSQL melalui Eloquent ORM, *View* dikelola melalui Blade dan Livewire, sementara *Controller* menangani penerimaan dan penerusan permintaan dari pengguna. Meski secara konsep MVC bersifat generik, implementasinya di Laravel cukup fleksibel sehingga pada beberapa fitur tertentu, seperti halaman dasbor, fungsi *Controller* digantikan sepenuhnya oleh komponen Livewire.

### 2.2.3 Framework Laravel
Laravel adalah kerangka kerja web berbasis PHP yang digunakan sebagai fondasi teknis dalam pengembangan sistem ini. Alasan pemilihannya tidak semata karena popularitasnya, melainkan karena Laravel menyediakan mekanisme bawaan seperti *service provider*, *job queue*, dan *scheduled command* yang cukup relevan dengan kebutuhan sistem pelaporan berkala [11]. Dalam sistem SIMUTU, perhitungan agregasi capaian mutu bulanan tidak ditulis di dalam kontroler atau tampilan, melainkan dikelola oleh sebuah *service class* tersendiri. Pemisahan ini sengaja dilakukan agar logika kalkulasi dapat diuji secara terpisah dan diperbarui tanpa risiko merusak bagian antarmuka.

### 2.2.4 Filament Panel Builder
Filament adalah paket administrasi untuk Laravel yang menyediakan komponen antarmuka berbasis *TALL Stack* (Tailwind, Alpine.js, Laravel, Livewire). Paket ini memungkinkan pembuatan tabel data, formulir, dan halaman pengelolaan berbasis Eloquent melalui pendefinisian skema komponen secara deklaratif, tanpa perlu menulis markup HTML dari awal. Pertimbangan penggunaan Filament pada sistem ini adalah kebutuhan konsistensi antarmuka di dua panel yang terpisah, yaitu panel admin untuk pengelolaan konfigurasi, dan panel unit untuk operasional harian, sehingga tidak diperlukan duplikasi kode antarmuka. Modul yang dibangun menggunakan Filament pada sistem SIMUTU meliputi pengelolaan kamus indikator, konfigurasi pemetaan unit kerja, serta halaman persetujuan dan ekspor laporan mutu.

### 2.2.5 Livewire
Livewire adalah kerangka kerja *full-stack* dalam ekosistem Laravel yang memungkinkan pembangunan komponen antarmuka dinamis dengan komunikasi asinkron antara sisi klien dan sisi server. Berbeda dengan pendekatan *Single Page Application* (SPA) yang memisahkan *frontend* dan *backend* secara penuh, Livewire mempertahankan logika di sisi server dan hanya memperbarui bagian antarmuka yang berubah melalui permintaan AJAX. Pada sistem SIMUTU, Livewire digunakan pada halaman pengisian data harian. Alasannya praktis: formulir pengisian memerlukan validasi silang antara dua kolom, yaitu nilai pembilang tidak boleh melebihi penyebut, dan validasi tersebut harus berjalan langsung saat pengguna memasukkan angka, bukan hanya saat tombol simpan ditekan. Pendekatan ini menghindari duplikasi aturan validasi antara sisi klien dan sisi server.

### 2.2.6 PostgreSQL
PostgreSQL adalah sistem manajemen basis data relasional bersifat sumber terbuka dengan dukungan kuat terhadap integritas data transaksional. Pilihannya atas MySQL pada penelitian ini didorong oleh dua kebutuhan teknis: pertama, sistem memerlukan *partial unique index*, yakni batasan keunikan yang hanya berlaku pada baris dengan status tertentu, misalnya hanya satu buku tahunan yang boleh berstatus aktif dalam satu tahun, dan fitur ini tidak tersedia secara langsung di MySQL [12]. Kedua, beberapa entitas dalam sistem menyimpan data konfigurasi dalam format JSON (seperti *snapshot* indikator pada saat buku tahunan dikunci), dan PostgreSQL mendukung kueri langsung terhadap kolom bertipe JSONB.

### 2.2.7 Role-Based Access Control (RBAC)
*Role-Based Access Control* (RBAC) adalah pendekatan pengelolaan hak akses yang menetapkan izin berdasarkan peran pengguna dalam organisasi, bukan berdasarkan identitas pengguna secara individual. Dalam sistem SIMUTU, terdapat empat peran yang mencerminkan hierarki operasional rumah sakit: *Pengisi Data Mutu Unit* yang bertugas memasukkan data harian indikator mutu melalui perangkat mobile, *Penanggung Jawab Mutu Unit* yang menyusun laporan unit, melakukan tindak lanjut mutu melalui siklus PDSA, dan menyetujui pengisian indikator, *administrator* yang mengelola seluruh konfigurasi sistem, serta *direktur* yang mengakses laporan tingkat rumah sakit secara keseluruhan tanpa wewenang mengubah data. Pembagian ini tidak hanya membatasi navigasi antarmuka, tetapi juga diterapkan pada level kueri basis data, sehingga pengisi data dari satu unit tidak dapat mengakses data unit lain meskipun mengetahui URL-nya.

### 2.2.8 Redis
Redis is a system for storing in-memory data that is used as a cache layer and a broker for background tasks [13]. On the SIMUTU system, Redis was chosen to handle two distinct issues. First, the calculation of quality indicator achievements, which involves summing daily data from all unit mappings within a month, is quite heavy if executed every time the report page is opened. Redis is used to store the calculation results temporarily, with an automatic invalidation policy whenever daily data changes. Second, Redis functions as a queue broker to manage tasks that do not need to run synchronously, such as generating PDFs or sending notifications.

### 2.2.9 Gotenberg PDF Generator
Gotenberg adalah layanan mikro berbasis Docker yang menyediakan antarmuka HTTP untuk mengonversi dokumen HTML, Office, dan format lainnya menjadi berkas PDF. Berbeda dengan pustaka rendering berbasis PHP seperti Dompdf yang memiliki keterbatasan dalam menerjemahkan aturan CSS modern, Gotenberg menggunakan peramban Chromium secara *headless* sehingga hasil renderingnya konsisten dengan tampilan di layar, termasuk tata letak berbasis CSS Grid dan Flexbox. Pada sistem SIMUTU, Gotenberg dijalankan sebagai layanan terpisah dalam jaringan Docker internal dan tidak dapat diakses langsung dari luar. Proses ekspor laporan mutu mengirimkan halaman HTML yang telah dirender ke Gotenberg melalui permintaan HTTP internal, dan berkas PDF yang dikembalikan kemudian disimpan ke penyimpanan awan untuk diunduh oleh pengguna melalui tautan bertanda tangan berdurasi terbatas.

### 2.2.10 Fonnte WhatsApp Gateway
Salah satu kendala dalam sistem pelaporan mutu berbasis formulir digital adalah kepatuhan pengguna dalam mengisi data secara rutin. Untuk mengatasi ini, sistem SIMUTU mengintegrasikan mekanisme notifikasi otomatis melalui WhatsApp menggunakan API Fonnte. Notifikasi dikirim oleh penjadwal sistem kepada penanggung jawab unit kerja yang belum menyelesaikan pengisian data harian setelah melewati batas toleransi waktu yang dikonfigurasi oleh admin. Pendekatan ini dipilih karena notifikasi berbasis pesan instan cenderung lebih langsung diterima dibandingkan notifikasi berbasis email, meskipun efektivitasnya tetap bergantung pada konsistensi operasional di lapangan.

---

## Daftar Pustaka

[1] E. Fitriani, D. Afandi, H. Herniwanti, N. Rany, and D. Jepisah, "Penerapan Indikator Nasional Mutu (INM) untuk Peningkatan Mutu Pelayanan dalam Pencapaian Standar Akreditasi Rumah Sakit di RSUD Bangkinang," *Jurnal Kreativitas Pengabdian Kepada Masyarakat (PKM)*, vol. 7, no. 2, pp. 517–529, Feb. 2024, doi: 10.33024/jkpm.v7i2.12278.

[2] S. Anugrahsari, D. Darmadjaja, I. Rosalina, and H. Djasri, "Pencapaian Indikator Mutu Nasional di Rumah Sakit Pendidikan," *Journal of Hospital Accreditation*, vol. 3, no. 1, pp. 52–56, 2021.

[3] A. Dewi, A. Suparman Wijaya, F. Eka Sukardi, and Y. Jalan Lingkar Selatan, "Hubungan Mutu, Indikator Kinerja Kunci, dan Kinerja Pelayanan Rumah Sakit (Studi Kasus pada Rumah Sakit Aumakes)."

[4] R. Rosita and A. R. Tanastasya, "Penetapan Mutu Rumah Sakit Berdasarkan Indikator Rawat Inap," 2019.

[5] E. Strategi et al., "Evaluation of Quality Improvement and Patient Safety Strategies in Hospital X Yogyakarta," *Jurnal Ilmu Kesehatan Masyarakat Berkala*, vol. 5, no. 2, pp. 12–29, 2020.

[6] V. Chain and R. T. S. Hariyati, "Pelaporan Indikator Mutu Keperawatan dengan Penerapan Berbasis Teknologi dan Sistem Informasi," *Journal of Telenursing (JOTING)*, vol. 5, no. 1, pp. 1499–1507, Jun. 2023, doi: 10.31539/joting.v5i1.5014.

[7] I. Pusdikasari, "Hospital Management Information System (SIMRS) in Improving Service Quality at Ogan Ilir Regional Hospital," *JKMP (Jurnal Kebijakan dan Manajemen Publik)*, vol. 13, no. 1, pp. 65–70, Apr. 2025, doi: 10.21070/jkmp.v13i1.1786.

[8] R. Rosita and A. Srirahayu, "Monitoring Mutu Pelayanan Rawat Inap Berbasis Komputerisasi."

[9] C. Afriani, Asriwati, and I. Ginting, "Analisis Mutu Pelayanan Kesehatan Terhadap Kepuasan Pasien di Ruang Rawat Kelas III Rumah Sakit Duta Indah Jakarta," *Jurnal Ilmiah Kedokteran dan Kesehatan*, vol. 2, no. 3, pp. 85–98, Jul. 2023, doi: 10.55606/klinik.v2i3.1885.

[10] A. Adiwarna, K. Galih, L. Dewi, I. Bernarto, and U. P. Harapan, "Comparative Analysis of Quality Indicator Achievements Between Quarters and the Effect of Outpatient Service Timeliness, Election Surgery Delay Control, and Doctor Visit Time Compliance on Clinical Pathway Compliance at Hospital X."

[11] M. N. Nasution and R. Maulana, "Pengembangan Aplikasi Sistem Informasi Akademik Berbasis Web Menggunakan Framework Laravel: Studi Kasus di SMK Assalam Depok," *Jurnal Informatika Terpadu (JIT)*, vol. 10, no. 2, pp. 156–164, 2024, doi: 10.54914/jit.v10i2.1436.

[12] M. R. Ath-Thaariq, A. Hamzah, and S. Raharjo, "Analisis Perbandingan Aspek Keamanan Basis Data Menggunakan Skema dan Tanpa Skema di PostgreSQL," *JNANALOKA*, vol. 5, no. 2, pp. 51–61, Sep. 2024, doi: 10.36802/jnanaloka.2024.v5-no2-51-61.

[13] M. I. Zulfa, A. Fadli, and A. W. Wardhana, "Strategi caching aplikasi berbasis in-memory menggunakan Redis server untuk mempercepat akses data relasional," *Jurnal Teknologi dan Sistem Komputer*, vol. 8, no. 2, pp. 157-163, 2020, doi: 10.14710/jtsiskom.8.2.2020.157-163.

[14] Kementerian Kesehatan Republik Indonesia, *Peraturan Menteri Kesehatan Republik Indonesia Nomor 30 Tahun 2022 tentang Indikator Nasional Mutu Pelayanan Kesehatan Tempat Praktik Mandiri Dokter dan Dokter Gigi, Klinik, Pusat Kesehatan Masyarakat, Laboratorium Kesehatan, dan Unit Transfusi Darah*, Jakarta: Kemenkes RI, 2022.

[15] E. Sutinah, M. A. Wicaksono, and R. Syahrial, "Pengembangan Sistem Informasi Pelayanan Medis Rawat Jalan dengan Pendekatan System Development Life Cycle Model Waterfall: Studi Kasus Rumah Sakit Daan Mogot Tangerang," *Jurnal Sistem Informasi STMIK Antar Bangsa*, vol. 3, no. 1, pp. 53–61, Feb. 2014.
