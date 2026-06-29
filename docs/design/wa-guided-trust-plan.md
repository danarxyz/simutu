# WhatsApp Guided Trust Layer Plan

**Status:** Backlog implementasi UX  
**Target utama:** Admin Komite Mutu  
**Scope:** Memperkuat pengalaman WhatsApp yang sudah ada agar terasa aman, jelas, dan bisa ditangani admin non-teknis.

Dokumen ini menjadi panduan final untuk membuat fitur WhatsApp di SIMUTU menjawab pertanyaan trust paling penting dalam 10 detik:

1. WA benar-benar terkirim atau tidak?
2. Nomor pengirim masih aman atau sedang berisiko?
3. Pengiriman berikutnya aman dilanjutkan, perlu diperlambat, atau harus ditahan?
4. Jika gagal, masalahnya di penerima, koneksi, kuota, template, atau pola kirim?
5. Apa tindakan paling aman sekarang?

Fokus v1 bukan menambah integrasi WA baru dari nol. Fokusnya adalah membuat status, error, retry, template, risiko ban, dan aksi kirim WA menjadi dipandu, tidak teknis, dan tidak membuat admin takut salah kirim atau merusak reputasi nomor pengirim.

Pengiriman WA juga tidak boleh terasa seperti operasi tersembunyi di belakang layar. Setiap admin klik kirim WA, dan setiap scheduler mengirim otomatis, harus meninggalkan pengalaman UI yang terasa: ada status bergerak, feedback, jejak riwayat, dan penjelasan apa yang sedang dilakukan sistem.

---

## Prinsip UX

### 1. Bahasa Admin, Bukan Bahasa Gateway

Admin tidak perlu melihat istilah seperti token, webhook, circuit breaker, provider, payload, atau Fonnte untuk menyelesaikan masalah umum.

| Hindari | Gunakan |
| --- | --- |
| Token invalid | Koneksi WhatsApp perlu dicek |
| Circuit breaker open | Pengiriman otomatis sedang ditahan |
| Webhook stale | Status perangkat belum diperbarui |
| Provider returned 429 | Pengiriman terlalu sering, sistem menunggu sebentar |
| Not registered WA | Nomor penerima belum terdaftar di WhatsApp |

Istilah teknis boleh tetap ada di detail diagnostik admin lanjutan, tetapi tidak menjadi pesan utama halaman.

### 2. Trust State Lebih Penting dari Status Teknis

Admin tidak hanya butuh tahu "berhasil" atau "gagal". Admin butuh tahu apakah sistem WA sedang aman dipakai.

Setiap ringkasan WA harus menjawab lima hal:

```text
Terkirim: 38 dari 41 pesan terkirim hari ini.
Risiko nomor: Rendah, tidak ada lonjakan gagal.
Keputusan sistem: Pengiriman otomatis tetap berjalan.
Masalah utama: 3 nomor PIC tidak terdaftar di WhatsApp.
Aksi aman: Perbaiki nomor PIC, jangan retry massal.
```

Jika ada risiko ke nomor pengirim:

```text
Terkirim: 12 dari 31 pesan terkirim dalam 1 jam terakhir.
Risiko nomor: Tinggi, banyak pesan tidak mendapat respons.
Keputusan sistem: Pengiriman otomatis ditahan 30 menit.
Masalah utama: Koneksi WA tidak stabil.
Aksi aman: Cek koneksi dan tunggu sistem membuka pengiriman otomatis.
```

### 3. Setiap Error Tetap Harus Punya Arah

Setiap status WA wajib mengikuti pola:

```text
Apa: WA gagal dikirim ke Laboratorium.
Kenapa: Nomor penerima belum terdaftar di WhatsApp.
Dampak: PIC mungkin tidak menerima reminder pengisian Juni 2026.
Aksi: Perbaiki nomor PIC.
```

Pesan yang hanya mengatakan "gagal", "error", atau "terjadi kesalahan" tidak boleh muncul sebagai pesan utama.

### 4. Aksi Kirim Harus Terasa Aman

Semua aksi kirim manual wajib menampilkan:

- Preview pesan yang sudah dirender, bukan template mentah `{{placeholder}}`.
- Daftar penerima atau ringkasan penerima.
- Nomor tujuan yang akan dipakai.
- Unit, periode, dan konteks bisnis.
- Estimasi kuota yang digunakan.
- Penilaian risiko pengiriman saat ini.
- Konfirmasi eksplisit sebelum pengiriman.

Jika data penting belum lengkap, tombol kirim dinonaktifkan dan tooltip/callout menjelaskan data yang harus diperbaiki.

Jika risiko nomor sedang tinggi, aksi kirim manual harus dibatasi atau diberi warning keras:

```text
Pengiriman WA sedang berisiko tinggi.
Banyak pesan gagal karena koneksi tidak stabil. Mengirim pesan massal sekarang bisa meningkatkan risiko pembatasan nomor.
```

### 5. Action Zone Hanya Muncul Saat Relevan

Halaman WhatsApp tidak boleh penuh tombol permanen. Admin melihat tindakan hanya ketika ada kondisi yang membutuhkan tindakan.

Contoh:

- Koneksi bermasalah -> tampilkan "Cek Koneksi".
- Kuota hampir habis -> tampilkan "Atur Pengiriman Non-Kritis".
- Ada nomor gagal berulang -> tampilkan "Perbaiki Nomor".
- Pengiriman ditahan -> tampilkan "Lihat Pesan Tertahan".

### 6. Pengiriman Harus Terlihat

WA tidak boleh terasa seperti job queue gelap. Admin harus melihat transisi status dari tindakan yang baru saja terjadi.

Untuk kirim manual:

```text
Klik Kirim WA
-> tombol berubah "Menyiapkan..."
-> modal menampilkan "3 pesan masuk antrean"
-> toast: "WA sedang dikirim ke 3 PIC"
-> row log muncul dengan status "Menunggu"
-> status berubah menjadi "Terkirim", "Belum Pasti", atau "Perlu Perbaikan"
```

Untuk scheduler:

```text
Scheduler berjalan 09:00
-> action zone/riwayat menampilkan "Reminder otomatis sedang diproses"
-> ringkasan muncul: "12 reminder otomatis dijadwalkan"
-> log menandai sumber: "Otomatis dari Jadwal"
-> jika ada yang dilewati, tampilkan alasan: "3 unit dilewati karena nomor belum valid"
```

Micro interaction wajib proporsional. Jangan pakai modal untuk proses otomatis yang tidak butuh keputusan. Jika admin tidak sedang membuka halaman, scheduler cukup meninggalkan activity summary dan log yang jelas saat admin masuk. Gunakan toast, badge, table row highlight, skeleton singkat, dan timestamp.

---

## WhatsApp Command Center

Halaman `WaNotificationLog` menjadi pusat kendali WhatsApp, bukan sekadar daftar log. Susunan prioritas:

1. Trust strip
2. Delivery certainty
3. Sender risk meter
4. Sending activity strip
5. Action zone
6. Problem recipients
7. Riwayat pengiriman
8. Template dan pengaturan terkait

### Trust Strip

Trust strip adalah sinyal pertama yang dilihat admin. Tujuannya bukan hanya menyatakan "WA hidup", tetapi memberi keputusan operasional: lanjut, hati-hati, atau tahan.

| State | Label | Makna Admin | Komponen Pendukung |
| --- | --- | --- | --- |
| `safe` | Aman | WA terkirim normal dan risiko nomor rendah. | Badge success, delivery rate, last success, sisa kuota |
| `watch` | Perlu Dipantau | Ada gejala gagal, tetapi pengiriman masih aman jika terbatas. | Badge warning, failure spike, CTA lihat penyebab |
| `risk_high` | Risiko Tinggi | Mengirim massal sekarang bisa membahayakan reputasi nomor. | Badge danger, alasan risiko, CTA tahan/perlambat |
| `held` | Ditahan | Sistem menahan pengiriman otomatis agar tidak menambah risiko. | Badge danger, jumlah pesan tertahan, ETA buka otomatis |
| `quota_low` | Kuota Hampir Habis | Pesan non-kritis perlu dibatasi agar pesan penting tetap aman. | Badge warning/danger, sisa kuota, CTA atur prioritas |

Copy trust strip harus pendek:

```text
Aman
38 dari 41 WA terkirim hari ini. Risiko nomor rendah. Sisa kuota bulan ini 247 dari 800.

Perlu Dipantau
7 pesan gagal hari ini. Pengiriman masih berjalan, tetapi cek nomor PIC yang bermasalah.

Risiko Tinggi
12 pesan gagal dalam 1 jam terakhir. Hindari pengiriman massal sampai koneksi stabil.

Ditahan
Pengiriman otomatis sedang ditahan 30 menit untuk melindungi nomor WA dari pola gagal berulang.

Kuota Hampir Habis
Sisa 42 pesan bulan ini. Reminder manual dibatasi agar pesan penting tetap terkirim.
```

### Delivery Certainty

Admin harus bisa membedakan tiga kondisi:

| Kondisi | Makna |
| --- | --- |
| Terkirim | Provider menerima dan menyatakan pesan terkirim/terproses. |
| Belum Pasti | Pesan sudah masuk antrean, ditahan, atau status provider belum final. |
| Tidak Terkirim | Pengiriman gagal dan butuh retry atau perbaikan data. |

Ringkasan delivery certainty:

```text
Hari ini
Terkirim: 38
Belum pasti: 2
Tidak terkirim: 3
```

Untuk pesan "belum pasti", copy harus jujur:

```text
WA sudah masuk antrean, tetapi belum ada status terkirim.
```

Jangan tampilkan pending sebagai sukses.

### Sender Risk Meter

Sender risk meter menjawab: "Aman dan tidak bahaya kah untuk nomor kita?"

Sinyal risiko v1:

- Banyak gagal dalam waktu pendek.
- Banyak retry ke nomor yang sama.
- Banyak nomor tidak valid/tidak terdaftar.
- Pengiriman massal terlalu rapat.
- Kuota harian/bulanan mendekati batas.
- Koneksi/device sering timeout.
- Banyak pesan tertahan karena circuit/cooldown.

Level risiko:

| Level | Label | Keputusan UX |
| --- | --- | --- |
| `low` | Risiko Rendah | Pengiriman normal boleh jalan. |
| `medium` | Perlu Hati-hati | Izinkan kirim terbatas, tampilkan warning dan saran. |
| `high` | Risiko Tinggi | Blokir bulk manual non-kritis dan tahan otomatis jika perlu. |
| `blocked` | Ditahan Sistem | Tidak kirim otomatis kecuali notifikasi kritis. |

Copy:

```text
Risiko Rendah
Pola kirim normal. Tidak ada lonjakan gagal atau retry berulang.

Perlu Hati-hati
Beberapa nomor gagal berulang. Hindari retry massal sebelum nomor diperbaiki.

Risiko Tinggi
Banyak pesan gagal dalam waktu pendek. Mengirim massal sekarang bisa meningkatkan risiko pembatasan nomor.

Ditahan Sistem
SIMUTU menahan pengiriman otomatis sementara untuk melindungi nomor WA.
```

### Mass Send and Retry Policy

Kebijakan dasar: **tidak ada tombol "retry semua" dan tidak ada mass send bebas**.

SIMUTU boleh punya pengiriman ke banyak penerima, tetapi harus berupa bulk send terkontrol, bukan blast tanpa guardrail.

| Aksi | Status v1 | Aturan |
| --- | --- | --- |
| Bulk reminder manual dari Monitoring | Boleh terbatas | Wajib safe-send preview, cek risiko, cek kuota, skip nomor bermasalah, stagger antar pesan |
| Scheduler otomatis | Boleh terbatas | Hanya event/rule yang aktif, hormati cooldown/quota/risk, catat source `Otomatis dari Jadwal` |
| Retry satu pesan | Boleh | Hanya jika retryable, tampilkan alasan, buat log attempt baru |
| Retry beberapa pesan terpilih | Opsional fase lanjut | Hanya filtered retryable, maksimal jumlah kecil, wajib preview daftar dan risk check |
| Retry semua gagal | Tidak boleh | Terlalu berisiko karena mencampur error permanen, nomor buruk, dan koneksi bermasalah |
| Mass send bebas ke nomor manual | Tidak boleh | Tidak ada konteks unit/periode/template dan berisiko terlihat seperti spam |
| Retry error permanen | Tidak boleh | Harus perbaiki data dulu, bukan kirim ulang |

Copy untuk disabled action:

```text
Kirim ulang massal dinonaktifkan.
Beberapa kegagalan berasal dari nomor yang tidak valid. Perbaiki nomor terlebih dahulu agar tidak menambah pola gagal berulang.
```

Copy untuk bulk reminder yang masih aman:

```text
12 reminder siap dikirim.
3 penerima dilewati karena nomor belum valid. Sistem akan memberi jeda antar pesan agar pengiriman lebih aman.
```

Jika risiko nomor sedang tinggi:

```text
Pengiriman massal ditahan.
Banyak pesan gagal dalam waktu pendek. Tunggu koneksi stabil atau kirim hanya pesan penting.
```

### Sending Activity Strip

Sending activity strip membuat aktivitas WA terasa hidup tanpa mengganggu kerja admin.

Tampilkan strip hanya jika ada aktivitas dalam 10 menit terakhir atau ada job yang masih menunggu/ditahan.

State:

| State | Copy | Micro Interaction |
| --- | --- | --- |
| `preparing` | Menyiapkan pesan WA... | Tombol disabled, progress halus, tanpa spinner besar |
| `queued` | 12 pesan masuk antrean WA. | Badge `Menunggu`, row baru highlight 2 detik |
| `sending` | Mengirim 4 dari 12 pesan. | Progress text, polling ringan 30 detik |
| `partial` | 9 terkirim, 3 perlu dicek. | Badge warning, CTA lihat yang perlu dicek |
| `done` | 12 pesan WA selesai diproses. | Toast success, activity strip hilang setelah beberapa detik |
| `held` | 6 pesan ditahan untuk melindungi nomor WA. | Badge danger, CTA lihat alasan |

Copy manual:

```text
WA sedang dikirim ke 3 PIC.
Kamu bisa tetap bekerja. Status akan diperbarui di riwayat.
```

Copy scheduler:

```text
Reminder otomatis sedang diproses.
Sumber: Jadwal SIMUTU 09:00.
```

Jika scheduler melewati penerima:

```text
3 reminder otomatis dilewati karena nomor PIC belum valid.
Tidak ada retry otomatis untuk nomor ini agar tidak menambah risiko gagal berulang.
```

### Action Zone

Action zone hanya tampil jika ada masalah. Setiap item terdiri dari:

- Judul manusia.
- Dampak operasional.
- CTA utama.
- CTA sekunder jika perlu.

Contoh item:

```text
Pengiriman otomatis sedang ditahan
Dampak: Reminder rutin belum dikirim sampai koneksi stabil.
Alasan aman: Sistem menahan pengiriman agar nomor WA tidak terus mengirim saat gagal berulang.
CTA utama: Cek Koneksi
CTA sekunder: Lihat Pesan Tertahan
```

```text
12 nomor gagal berulang
Dampak: PIC unit terkait mungkin tidak menerima reminder bulan ini.
Alasan aman: Jangan retry massal sebelum nomor diperbaiki karena bisa menambah pola gagal.
CTA utama: Perbaiki Nomor
CTA sekunder: Hubungi Manual
```

```text
Kuota tinggal 42 pesan
Dampak: Reminder manual bisa menghabiskan kuota untuk notifikasi penting.
Alasan aman: Pesan non-kritis perlu dibatasi.
CTA utama: Atur Pengiriman Non-Kritis
CTA sekunder: Lihat Riwayat Kuota
```

### Problem Recipients

Widget problem recipients menampilkan nomor atau user yang gagal berulang, bukan semua error.

Kriteria v1:

- Muncul jika nomor gagal minimal 3 kali dalam periode observasi.
- Prioritaskan error permanen: nomor kosong, nomor tidak valid, tidak terdaftar WA, opt-out, WA belum dikonfirmasi.
- Kelompokkan berdasarkan user/unit bila tersedia.

Kolom minimum:

| Kolom | Isi |
| --- | --- |
| Penerima | Nama user/PIC atau nomor jika user tidak diketahui |
| Unit | Unit terkait |
| Masalah | Bahasa manusia |
| Dampak | Reminder/status apa yang tidak diterima |
| Risiko | Apakah aman retry atau harus perbaiki data dulu |
| Terakhir Gagal | Waktu terakhir |
| Aksi | Perbaiki Nomor, Lihat User, Hubungi Manual |

CTA:

- `Perbaiki Nomor` -> edit user terkait jika ada.
- `Lihat User` -> buka halaman detail user.
- `Hubungi Manual` -> deep link WA admin dengan pesan prefilled jika nomor masih bisa dipakai, atau instruksi hubungi lewat kanal lain jika nomor kosong/tidak valid.

### Riwayat Pengiriman

Riwayat pengiriman tetap berbentuk table Filament, tetapi setiap row gagal harus memperlihatkan guidance.

Setiap row wajib menampilkan sumber pengiriman:

| Source | Label UI |
| --- | --- |
| manual action | Dikirim Admin |
| scheduler | Otomatis dari Jadwal |
| retry | Kirim Ulang |
| test send | Uji Template |

Row yang baru dibuat dari aksi admin atau scheduler diberi highlight singkat agar admin melihat bahwa sistem benar-benar membuat pekerjaan pengiriman.

Status utama:

| Status Teknis | Label UI | Pesan Utama |
| --- | --- | --- |
| `sent` | Terkirim | WA berhasil dikirim ke penerima. |
| `pending` | Menunggu | WA sudah masuk antrean dan akan dikirim. |
| `held` | Ditahan | WA belum dikirim karena sistem sedang menahan pengiriman otomatis. |
| `failed` retryable | Gagal Sementara | WA belum terkirim karena koneksi atau antrean bermasalah. |
| `failed` permanent | Perlu Perbaikan Data | WA tidak bisa dikirim sebelum data penerima diperbaiki. |

Row detail untuk error wajib menampilkan:

```text
Apa: WA gagal dikirim ke PIC Laboratorium.
Kenapa: Nomor penerima belum terdaftar di WhatsApp.
Dampak: PIC mungkin tidak menerima reminder pengisian Juni 2026.
Risiko: Retry tidak aman karena nomor ini akan tetap gagal.
Aksi: Perbaiki nomor PIC sebelum kirim ulang.
```

Tombol retry hanya muncul jika `WaFailureClassifier::isRetryable()` bernilai true. Error permanen tidak boleh masuk bulk retry.

Tidak boleh ada action `Retry Semua Gagal`. Jika suatu fase lanjut membutuhkan retry multi-select, action harus:

- Hanya memilih log retryable.
- Membatasi jumlah attempt per aksi.
- Menampilkan daftar penerima dan alasan retry.
- Menjalankan risk check sebelum submit.
- Menolak submit jika risiko nomor sedang tinggi.
- Membuat log baru per attempt, bukan mengubah log lama.

---

## Failure Guidance Service

Tambahkan service kecil `WaFailureGuidanceService` untuk mengubah error mentah menjadi guidance manusia.

### Output Shape

```php
[
    'severity' => 'warning',
    'category' => 'nomor',
    'message' => 'Nomor penerima belum terdaftar di WhatsApp.',
    'impact' => 'PIC mungkin tidak menerima reminder pengisian Juni 2026.',
    'safety_note' => 'Retry tidak aman sampai nomor diperbaiki.',
    'recommended_action' => 'Perbaiki nomor PIC sebelum kirim ulang.',
    'cta_label' => 'Perbaiki Nomor',
    'cta_target' => 'user.edit',
    'retryable' => false,
]
```

### Category Mapping

| Raw Condition | Category | Severity | Retryable | CTA |
| --- | --- | --- | --- | --- |
| `no_phone_number` | nomor | danger | false | Perbaiki Nomor |
| `invalid_number` | nomor | danger | false | Perbaiki Nomor |
| `not_registered_wa` | nomor | warning | false | Hubungi Manual |
| `wa_not_confirmed` | preferensi_user | warning | false | Lihat User |
| `wa_opt_out` | preferensi_user | info | false | Lihat User |
| `daily_quota_exceeded` | kuota | warning | true | Lihat Kuota |
| `monthly_quota_exceeded` | kuota | danger | false | Atur Pengiriman |
| `connection_error` | koneksi | warning | true | Cek Koneksi |
| `timeout` | koneksi | warning | true | Coba Lagi |
| `token invalid` | konfigurasi | danger | false | Cek Koneksi |
| unknown | konfigurasi | warning | false | Lihat Detail |

`retryable` tetap mengikuti `WaFailureClassifier` existing agar tidak ada dua sumber kebenaran.

### Data Source v1

Tidak perlu migration baru.

Gunakan data existing:

- `wa_send_logs.status`
- `wa_send_logs.error_message`
- `wa_send_logs.recipient_phone`
- `wa_send_logs.unit_id`
- settings WA quota/cooldown/daily cap
- `users.phone_number`
- `users.wa_opt_out`
- `users.wa_confirmed_at`

---

## Fonnte Protocol Alignment

Tujuan integrasi Fonnte bukan menyembunyikan Fonnte sepenuhnya dari sistem, tetapi membuat batas antara SIMUTU dan Fonnte kecil, jelas, dan mudah mengikuti perubahan dokumentasi Fonnte.

Prinsip:

- Satu adapter resmi: semua panggilan Fonnte lewat client/adapter Fonnte.
- Satu audit boundary internal: alur kirim, retry, webhook, safety, dan status bisa direview dari entrypoint domain yang jelas.
- Satu mapper resmi: semua response/status Fonnte diubah ke status internal lewat mapper kecil.
- Satu audit trail: simpan identifier Fonnte yang dibutuhkan untuk debugging dan support.
- Webhook menjadi sumber utama status real-time.
- Polling hanya fallback diagnostik, bukan sumber utama delivery status.

### Internal Audit Boundary, Bukan Public API

Konsolidasi service WA tidak berarti membuat API publik baru. Ini adalah boundary internal agar code review dan audit keamanan bisa keras tetapi tetap mudah.

Masalah yang harus dihindari:

- Filament Page langsung memanggil Fonnte.
- Job langsung mengambil keputusan retry tanpa safety check.
- Controller webhook punya mapping status sendiri.
- Widget menghitung health/risk dengan query atau Redis key sendiri.
- Banyak service punya interpretasi berbeda tentang `sent`, `queued`, `failed`, `held`, dan `retryable`.

Targetnya: reviewer bisa mulai dari satu entrypoint domain, lalu melihat collaborator kecil yang masing-masing punya tanggung jawab sempit.

Struktur audit yang disarankan:

```text
WaService / WaManager
-> send coordinator
-> safety policy
-> Fonnte protocol client
-> status mapper
-> failure guidance
-> metrics/health reader
```

Rule audit:

- Kode aplikasi boleh memanggil entrypoint domain WA.
- Hanya protocol client yang boleh melakukan HTTP ke Fonnte.
- Hanya status mapper yang boleh menerjemahkan response/webhook Fonnte.
- Hanya safety policy yang boleh memutuskan kirim, tahan, skip, atau retry.
- UI hanya membaca view model/guidance, bukan menghitung risk sendiri.

Dengan pola ini, service tetap bisa kecil, tetapi alur WA tidak terasa tercecer.

### Efficient Consolidation Path

Tidak perlu refactor besar dulu. Jalur yang paling efisien tetapi lebih baik dari kondisi sekarang:

1. Pertahankan `FonnteApiService` sebagai gateway/provider client.
2. Tambahkan `WaManager` atau `WaService` sebagai entrypoint domain internal.
3. Pindahkan keputusan high-level ke entrypoint ini: send manual, send scheduler, retry, webhook status, webhook device, health view.
4. Biarkan collaborator kecil tetap ada: quota, circuit breaker, metrics, classifier, template safety.
5. Larang caller baru memanggil collaborator secara bebas jika keputusan itu seharusnya lewat domain WA.

Target minimal:

```text
Filament Page / Scheduler / Controller / Job
-> WaManager
   -> FonnteApiService
   -> WaQuotaService
   -> WaCircuitBreaker
   -> WaFailureClassifier
   -> WaMetrics
```

Audit rule minimal:

- `FonnteApiService` tetap satu-satunya class yang HTTP ke Fonnte.
- `WaManager` menjadi satu-satunya class yang memutuskan boleh kirim, tahan, skip, retry.
- UI tidak boleh memanggil `FonnteApiService` langsung.
- Job kirim boleh memanggil gateway untuk eksekusi teknis, tetapi keputusan safety harus sudah lewat `WaManager` atau policy.
- Webhook controller dibuat tipis: validasi secret, lalu delegasi ke `WaManager`.

Ini lebih baik dari sekarang tanpa memaksa rename besar atau pindah namespace besar-besaran.

### Kontrak Send API

Saat SIMUTU memanggil `/send`, response Fonnte harus dipetakan secara eksplisit.

Field penting:

| Fonnte Field | Simpan/Pakai Untuk |
| --- | --- |
| `status` | Sukses/gagal request ke Fonnte |
| `detail` / `reason` | Guidance dan error classification |
| `id[]` | `wa_send_logs.fonnte_message_id` per target |
| `target[]` | Cocokkan response ke penerima |
| `process` | Status awal: pending/waiting/queued |
| `requestid` | Trace ID untuk support/debugging |

Rekomendasi schema jika v2 butuh migration:

- `wa_send_logs.fonnte_request_id` nullable string/indexed.
- `wa_send_logs.fonnte_state_id` nullable string/indexed.
- `wa_send_logs.fonnte_state` nullable string.
- `wa_send_logs.fonnte_raw_status` nullable string.
- `wa_send_logs.fonnte_last_payload` nullable json untuk sanitized payload webhook terakhir.

Jika v1 tidak migration, minimal simpan `id[]` yang sudah ada dan log `requestid` ke structured log.

### Parameter Send yang Harus Align

Gunakan parameter Fonnte sesuai dokumentasi:

| Parameter | Kebijakan SIMUTU |
| --- | --- |
| `target` | Selalu string, nomor sudah dinormalisasi. Untuk v1 lebih aman satu target per job agar log presisi. |
| `message` | Pesan final hasil render template, bukan raw placeholder. |
| `countryCode` | String `"62"`, bukan integer. |
| `typing` | `true` untuk pengalaman manusiawi, atau ikuti setting jika ingin konservatif. |
| `delay` | Gunakan hanya untuk multi-target Fonnte. Jika SIMUTU satu target per job, stagger tetap di queue/job. |
| `connectOnly` | `true` untuk pengiriman penting agar request ditolak saat device putus, bukan menumpuk diam-diam di Fonnte. |
| `preview` | `false` untuk link sensitif/sekali pakai agar Fonnte tidak membuka link hanya untuk preview. |
| `schedule` | Hindari v1; scheduler SIMUTU tetap source of truth jadwal. |
| `data` / `sequence` | Hindari v1 kecuali ada kebutuhan multi-message berurutan yang jelas. |

### Response Mapping

Response sukses Fonnte berarti pesan masuk antrean Fonnte, bukan selalu sudah diterima PIC.

Mapping awal:

| Fonnte Response | Status Internal | Copy Admin |
| --- | --- | --- |
| `status=true`, `process=pending` | `queued` | WA masuk antrean pengiriman. |
| `status=true`, detail scheduled | `queued` / `scheduled` jika ada | WA dijadwalkan oleh sistem. |
| `status=true`, pending due server issue | `queued` + warning | WA diterima Fonnte, tetapi sedang menunggu sistem pengiriman stabil. |
| `status=false`, `token invalid` | `failed` | Koneksi WhatsApp perlu dicek. |
| `status=false`, `target invalid` | `failed` | Nomor penerima tidak valid. |
| `status=false`, `insufficient quota` | `failed` | Kuota WA tidak cukup. |
| `status=false`, `url unreachable` | `failed` | Lampiran/link tidak bisa dijangkau. |

UI tidak boleh menyebut `status=true` sebagai `Terkirim`. Label yang benar adalah `Menunggu` sampai webhook memberi status final.

### Webhook Status sebagai SSOT Delivery

Gunakan webhook update message status sebagai sumber utama perubahan status.

Field penting:

| Fonnte Webhook Field | Pakai Untuk |
| --- | --- |
| `device` | Verifikasi asal device dan observability |
| `id` | Cari `wa_send_logs.fonnte_message_id` |
| `status` | Status pengiriman utama |
| `stateid` | Korelasi state delivery |
| `state` | Delivery state tambahan |
| `timestamp` | Waktu event dari Fonnte jika tersedia |

Mapping status:

| Fonnte Status | Internal |
| --- | --- |
| `sent` | `sent`, tetapi tetap lihat `state` jika tersedia |
| `pending`, `processing`, `waiting` | `queued` / `waiting` |
| `invalid`, `expired`, `url unreachable`, `failed` | `failed` |

Status dan state tidak boleh dicampur. Jika Fonnte mengirim `status=sent` tetapi `state` menunjukkan pembatasan/masalah delivery, UI harus memakai kategori `Belum Pasti` atau `Perlu Dicek`, bukan sukses penuh.

Copy:

```text
WA sudah diproses, tetapi status penerimaan belum pasti.
Sistem mendeteksi kemungkinan pembatasan dari WhatsApp. Hindari pengiriman massal dulu.
```

### Webhook Device Status

Device webhook menjadi sumber utama kondisi koneksi nomor pengirim.

Field penting:

| Fonnte Field | Pakai Untuk |
| --- | --- |
| `device` | Nomor/device yang terhubung |
| `status` | `connect` / `disconnect` |
| `timestamp` | Waktu status dari Fonnte |
| `reason` | Guidance koneksi |

Mapping:

| Fonnte Device Status | Internal |
| --- | --- |
| `connect` | device connected, breaker close jika tidak ada risiko lain |
| `disconnect` | device disconnected, tahan pengiriman non-kritis |

UI copy:

```text
Nomor WA pengirim terputus.
Pengiriman otomatis non-kritis ditahan sampai koneksi kembali stabil.
```

### Webhook Contract

Webhook Fonnte harus diperlakukan sebagai protokol, bukan endpoint bebas.

Aturan:

- Endpoint webhook menerima POST.
- Selalu balas HTTP 200 untuk payload valid/terproses, termasuk payload yang tidak mengubah data.
- Balas 403 hanya untuk secret invalid.
- Dedupe event berdasarkan kombinasi `id/status/stateid/state` dalam window pendek.
- Jangan jalankan proses berat di request webhook; update status cepat, dispatch job jika perlu.
- Log payload sanitized untuk debug, jangan log isi pesan penuh jika mengandung data sensitif.
- Tambahkan health signal `last_webhook_received_at`.

### Gap yang Perlu Ditutup

Gap prioritas agar implementasi makin align dengan Fonnte:

1. Simpan atau log `requestid` dari semua response `/send`.
2. Simpan `stateid` dan `state` dari status webhook.
3. Pisahkan UI `sent` dari Fonnte status dan `delivered certainty` dari Fonnte state.
4. Pastikan semua send memakai `connectOnly=true` kecuali ada alasan eksplisit.
5. Pastikan `countryCode` selalu string `"62"`.
6. Matikan `preview` untuk link sensitif.
7. Jadikan webhook status/device sebagai SSOT, polling device hanya fallback.
8. Tambahkan halaman/aksi `Cek Sinkronisasi Fonnte` untuk admin teknis: webhook URL aktif, device connect, last webhook, requestid terakhir, quota.

### Admin UI untuk Alignment

Tampilkan status integrasi dalam bahasa admin:

```text
Koneksi Fonnte sinkron
Status pengiriman diterima real-time. Webhook terakhir masuk 2 menit lalu.
```

```text
Status Fonnte belum masuk
WA sudah masuk antrean, tetapi SIMUTU belum menerima kabar terbaru dari Fonnte.
```

```text
Koneksi Fonnte perlu dicek
SIMUTU belum menerima update perangkat. Pengiriman non-kritis ditahan sementara.
```

Istilah `Fonnte` boleh muncul di area teknis/admin integrasi, tetapi bukan sebagai pesan utama untuk problem operasional biasa.

---

## Safe-Send Confirmation

Semua integrasi yang mengirim WA manual harus memakai modal konfirmasi aman berbasis Filament Action, bukan modal custom kompleks.

Setelah admin menekan `Kirim WA`, pengalaman tidak berhenti di modal. Admin harus melihat bahwa sistem sedang bekerja.

### Struktur Modal

```text
Judul: Kirim Reminder WA?

Ringkasan:
- Unit: Laboratorium, Radiologi, IGD
- Periode: Juni 2026
- Penerima: 3 PIC
- Nomor: 62812..., 62813..., 62821...
- Kuota dipakai: 3 pesan
- Risiko nomor saat ini: Rendah

Preview Pesan:
[pesan final yang akan diterima PIC]

Konfirmasi:
[ ] Saya sudah memeriksa unit, penerima, nomor, isi pesan, dan risiko pengiriman.

Tombol:
Kirim WA
Batal
```

Submit ditolak jika checkbox konfirmasi belum dicentang.

### Setelah Submit

Gunakan micro interaction berurutan:

1. Tombol `Kirim WA` berubah menjadi `Menyiapkan...` dan disabled.
2. Modal menampilkan status ringkas: `Membuat antrean pengiriman`.
3. Setelah log dibuat, modal boleh tertutup.
4. Toast muncul: `WA sedang dikirim ke 3 PIC. Status bisa dilihat di Riwayat WA.`
5. Halaman menampilkan activity strip atau row highlight dengan status `Menunggu`.
6. Jika status final masuk, badge berubah ke `Terkirim`, `Belum Pasti`, atau `Perlu Perbaikan`.

Untuk aksi yang menghasilkan banyak pesan, jangan tunggu semua selesai sebelum memberi feedback. Yang penting admin tahu pesan sudah masuk antrean dan bisa dipantau.

Safe-send tidak berarti semua bulk action boleh dilakukan. Safe-send hanya boleh membuka bulk reminder yang punya konteks jelas: unit, periode, event, template, penerima, kuota, dan risk check. Aksi tanpa konteks seperti "kirim WA bebas ke banyak nomor" tidak masuk scope v1.

### Monitoring Pengisian

Preview wajib menampilkan:

- Unit.
- PIC.
- Nomor.
- Periode.
- Jumlah hari belum lengkap.
- Template final.
- Jumlah unit yang akan menerima WA.
- Estimasi kuota.
- Risiko pengiriman saat ini.
- Jumlah penerima yang akan dilewati karena tidak aman dikirim.

Untuk bulk reminder, tampilkan ringkasan:

```text
Ini akan mengirim reminder ke 12 unit dan memakai 12 pesan dari 247 kuota tersisa bulan ini.
Risiko nomor saat ini rendah.
```

Jika ada penerima bermasalah:

```text
3 unit tidak akan menerima WA karena nomor PIC belum valid.
Nomor ini dilewati agar sistem tidak retry ke tujuan yang pasti gagal.
```

CTA: `Lihat Nomor Bermasalah`.

### Reset Password

Jika reset password via WA tersedia:

- Tampilkan nomor tujuan sebelum kirim.
- Tampilkan fallback password sekali tampil jika WA gagal.
- Jelaskan bahwa password sementara tidak akan bisa dilihat lagi setelah modal ditutup.
- Jangan kirim ulang otomatis untuk nomor permanen bermasalah.

Copy:

```text
Password sementara akan dikirim ke nomor 62812....
Jika WA gagal, salin password dari layar ini dan hubungi user secara manual.
```

### Validasi/Revisi

Preview wajib menampilkan:

- Penerima.
- Unit.
- Indikator/periode.
- Status valid/tidak valid.
- Pesan ringkas yang akan diterima.

Copy tidak boleh menyalahkan user. Gunakan bahasa operasional:

```text
Data perlu diperbaiki sebelum finalisasi laporan.
```

### Kalender Terkunci

Jika unit perlu menghubungi admin karena kalender terkunci, gunakan deep link ke admin dengan pesan prefilled.

Isi pesan minimal:

```text
Halo Admin SIMUTU, mohon bantuan pembukaan kalender.
Unit: Laboratorium
Bulan: Juni 2026
Masalah: Ada hari input yang perlu diperbaiki setelah periode terkunci.
```

---

## Template Pesan

Template WA harus aman untuk diedit admin non-teknis.

### Preview Real

Form template wajib menampilkan preview dengan data contoh realistis:

- Nama unit.
- Nama PIC.
- Bulan/tahun.
- Jumlah hari belum lengkap.
- Link SIMUTU jika ada.

Preview tidak boleh menampilkan `{{placeholder}}` sebagai hasil akhir.

### Validasi Placeholder

Sebelum simpan:

- Placeholder yang tidak dikenal -> tampilkan error inline.
- Placeholder wajib yang hilang -> tampilkan warning.
- Placeholder masih mentah di preview -> blokir test-send.

Copy:

```text
Placeholder {{nama_pic}} tidak tersedia untuk template ini.
Gunakan salah satu: {{unit_name}}, {{period}}, {{incomplete_days}}.
```

### Warning Keamanan

Tampilkan callout jika pesan:

- Terlalu panjang.
- Terlihat promosi.
- Tidak menyebut SIMUTU RS Prima Medika.
- Mengandung data sensitif yang tidak perlu.
- Mengandung link tidak dikenal.

Copy:

```text
Pesan ini belum menyebut SIMUTU RS Prima Medika. Tambahkan identitas sistem agar penerima tidak mengira pesan spam.
```

### Reset ke Template Bawaan

Sediakan tombol `Reset ke Template Bawaan` dengan konfirmasi.

Modal:

```text
Reset template?
Perubahan teks saat ini akan diganti dengan template bawaan SIMUTU.
```

---

## Settings dan Koneksi

Halaman settings harus memakai label operasional.

| Setting Teknis | Label UI |
| --- | --- |
| `wa_monthly_cap` | Batas Pesan Bulanan |
| `wa_quota_warning_threshold` | Peringatan Saat Sisa Kuota |
| `wa_stagger_seconds` | Jarak Aman Antar Pesan |
| `wa_cooldown_hours` | Jeda Kirim ke Nomor yang Sama |
| token/API key | Kunci Koneksi WhatsApp |
| webhook secret | Kunci Penerimaan Status |

Gunakan helper text:

```text
Batas Pesan Bulanan
Jumlah maksimal pesan WA yang boleh digunakan SIMUTU dalam satu bulan. Default 800 agar masih ada cadangan untuk pesan penting.
```

```text
Jarak Aman Antar Pesan
SIMUTU memberi jeda antar pesan massal agar pengiriman lebih stabil.
```

Untuk koneksi:

```text
Koneksi WhatsApp perlu dicek.
Pengiriman belum tentu gagal semua, tetapi status perangkat tidak bisa dipastikan.
```

CTA: `Cek Koneksi`.

---

## UI Implementation Notes

Gunakan komponen Filament/Livewire existing sejauh cukup:

- Filament Table untuk riwayat.
- Badge untuk status.
- Action untuk retry, perbaiki nomor, cek koneksi.
- Modal Action dengan `requiresConfirmation()` dan form checkbox untuk safe-send.
- Notification untuk hasil aksi user.
- Callout untuk warning template/settings.
- Widget untuk trust strip, delivery certainty, sender risk meter, sending activity strip, action zone, dan problem recipients.
- Polling ringan untuk status pengiriman yang baru dibuat.
- Row highlight singkat untuk log baru.
- Badge source untuk membedakan `Dikirim Admin`, `Otomatis dari Jadwal`, `Kirim Ulang`, dan `Uji Template`.

Komponen yang diperkuat:

- `WaNotificationLog`
- `WaActionZoneWidget`
- `WaProblemRecipientsWidget`
- `WaHealthStripWidget`
- sending activity widget/strip jika belum ada padanannya
- widget baru/renamed untuk delivery certainty dan sender risk meter jika existing widget tidak cukup
- `WaTemplateResource`
- halaman `SystemSettings`

Jangan bangun UI custom besar jika Filament Action, Modal, Notification, Table, Badge, dan Callout cukup.

---

## Test Plan

### Feature Tests

- Admin melihat guidance untuk `no_phone_number`.
- Admin melihat guidance untuk `wa_not_confirmed`.
- Admin melihat guidance untuk `wa_opt_out`.
- Admin melihat guidance untuk `daily_quota_exceeded`.
- Admin melihat guidance untuk `not_registered_wa`.
- Admin melihat guidance untuk `connection_error`.
- Admin melihat guidance untuk token invalid.
- Admin melihat ringkasan terkirim, belum pasti, dan tidak terkirim.
- Admin melihat risk meter rendah/sedang/tinggi/ditahan berdasarkan pola gagal dan retry.
- Bulk send non-kritis diblokir saat risiko nomor tinggi.
- Tidak ada action `Retry Semua Gagal`.
- Retry multi-select, jika kelak dibuat, hanya menerima log retryable dan jumlah terbatas.
- Bulk reminder manual melewati nomor permanen bermasalah.
- Mass send bebas ke nomor manual tidak tersedia di v1.
- Pending/held tidak tampil sebagai sukses.
- Klik kirim manual membuat log `pending`/`queued` yang langsung terlihat di riwayat.
- Setelah klik kirim manual, admin melihat toast/activity strip, bukan hanya operasi selesai diam-diam.
- Pengiriman scheduler ditandai sebagai `Otomatis dari Jadwal`.
- Scheduler yang melewati penerima menampilkan alasan skip dalam riwayat atau activity summary.
- Tombol retry hanya muncul untuk error retryable.
- Error permanen tidak bisa dikirim ulang secara massal.
- Problem recipients hanya menampilkan nomor yang gagal berulang.
- Safe-send modal menolak submit jika checkbox konfirmasi belum dicentang.
- Preview safe-send menampilkan unit, PIC, nomor, periode, pesan final, kuota, dan risiko pengiriman.
- Response `/send` Fonnte `status=true/process=pending` dipetakan ke `queued`, bukan `sent`.
- Response `/send` Fonnte menyimpan `id[]` ke `fonnte_message_id` dan melog/menyimpan `requestid`.
- Status webhook Fonnte memperbarui log berdasarkan `id`.
- Webhook `stateid/state` tidak diabaikan jika tersedia.
- Device webhook `disconnect` menahan pengiriman non-kritis.
- Device webhook `connect` mengembalikan status koneksi tanpa menghapus risk signal lain.

### UX Acceptance Scenarios

- Admin membuka Status WhatsApp dan langsung tahu apakah sistem aman.
- Admin bisa membedakan pesan yang sudah terkirim, belum pasti, dan tidak terkirim.
- Admin tahu apakah pengiriman berikutnya aman atau berpotensi membahayakan nomor WA.
- Admin merasakan bahwa klik `Kirim WA` menghasilkan proses nyata: tombol berubah, toast muncul, dan log baru terlihat.
- Admin melihat aktivitas scheduler sebagai pekerjaan sistem yang transparan, bukan kejadian tersembunyi.
- Admin melihat nomor bermasalah dan tahu harus memperbaiki data user/unit.
- Admin mengirim reminder manual tanpa takut salah unit karena preview jelas.
- Admin menghadapi koneksi WA bermasalah dan mendapat instruksi `Cek Koneksi`, bukan pesan teknis mentah.
- Admin mengubah template dan melihat warning jika pesan terlalu panjang, promosional, atau tanpa identitas SIMUTU RS Prima Medika.

---

## Rollout Priority

1. Riwayat WA + `WaFailureGuidanceService`
2. Sending activity strip + source label manual/scheduler
3. Fonnte protocol alignment: requestid, stateid/state, webhook SSOT, response mapper
4. Trust strip + delivery certainty + sender risk meter
5. Action zone
6. Problem recipients
7. Safe-send confirmation untuk Monitoring Pengisian
8. Template preview + placeholder validation + reset default
9. Settings/koneksi dengan copy non-teknis
10. Safe-send untuk reset password, validasi/revisi, dan kalender terkunci

Urutan ini sengaja memulai dari area dengan risiko operasional paling tinggi: admin harus paham pesan mana yang benar-benar terkirim, mana yang belum pasti, apakah nomor pengirim masih aman, dan tindakan apa yang paling aman.

---

## Non-Goals v1

- Tidak menambah provider WhatsApp baru.
- Tidak membuat migration baru.
- Tidak membuat dashboard analytics WA besar.
- Tidak menjanjikan status delivery yang tidak tersedia dari provider.
- Tidak membuat animasi besar yang mengganggu workflow admin.
- Tidak menyediakan tombol `Retry Semua Gagal`.
- Tidak menyediakan mass send bebas ke daftar nomor manual.
- Tidak mengekspos istilah teknis sebagai UI utama.
- Tidak membuat modal custom jika Filament Action sudah cukup.
- Tidak mengubah kebijakan opt-out user.

---

## Definition of Done

- Admin bisa memahami apakah WA terkirim, belum pasti, atau gagal dalam 10 detik setelah membuka menu.
- Admin bisa melihat apakah nomor pengirim aman, perlu hati-hati, berisiko tinggi, atau sedang ditahan sistem.
- Sistem mencegah bulk send non-kritis saat risiko nomor tinggi.
- Sistem tidak menyediakan mass retry bebas atau retry semua gagal.
- Bulk send yang tersedia hanya bulk send terkontrol dengan konteks, preview, skip penerima bermasalah, kuota, stagger, dan risk check.
- Integrasi Fonnte punya mapper eksplisit untuk send response, status webhook, dan device webhook.
- `status=true` dari Fonnte tidak pernah otomatis tampil sebagai `Terkirim` sebelum status delivery final diterima.
- `requestid`, `id`, `stateid`, dan `state` Fonnte dipakai untuk audit/debugging sejauh tersedia.
- Webhook Fonnte menjadi sumber utama status real-time; polling hanya fallback diagnostik.
- Setiap kirim manual memberi micro interaction: loading state, toast/activity strip, dan log baru yang terlihat.
- Setiap kirim otomatis dari scheduler punya source label dan ringkasan aktivitas yang bisa dilihat admin.
- Semua error WA yang terlihat admin punya penyebab, dampak, dan tindakan.
- Aksi kirim manual punya preview final, penerima, nomor, kuota, risiko pengiriman, dan konfirmasi.
- Retry hanya tersedia untuk error yang aman diulang.
- Error permanen mengarahkan admin memperbaiki data, bukan mengulang kirim.
- Template pesan bisa diedit dengan preview real dan validasi placeholder.
- Tidak ada pesan utama yang memakai istilah token, webhook, circuit breaker, provider, atau Fonnte.
