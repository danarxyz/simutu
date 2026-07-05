# ADR-016 — PDF Export Driver: Gotenberg (Menggantikan dompdf)
**Tanggal:** 2026-04-16
**Status:** Accepted

---

## Konteks

PRD Section 10 mewajibkan export PDF laporan yang memuat visualisasi data:
- **Laporan Unit (PDF):** Halaman II = Bar Chart rekapitulasi antar indikator. Halaman III+ = Line Chart tren capaian per indikator.
- **Laporan RS (PDF):** Bar Chart (filter bulanan) atau Line Chart (filter > 1 bulan) di bawah setiap tabel indikator.

Chart-chart ini di-render menggunakan **Chart.js** — library JavaScript yang berjalan di browser.

Stack awal (`tech-stack.md`) mencatat `barryvdh/laravel-dompdf` sebagai PDF driver. Setelah dievaluasi, dompdf adalah **CSS 2.1 renderer murni berbasis PHP yang tidak mengeksekusi JavaScript sama sekali**. Konsekuensinya: Chart.js tidak bisa dirender oleh dompdf, sehingga semua chart di PDF akan kosong atau error.

Selain itu, PRD mencatat kebutuhan render **tanda tangan digital** menggunakan CSS `mix-blend-mode: multiply` agar background putih gambar TTD menjadi transparan. dompdf tidak mendukung CSS `mix-blend-mode`.

---

## Keputusan

**Ganti `barryvdh/laravel-dompdf` dengan `spatie/laravel-pdf v2` menggunakan Gotenberg driver.**

Gotenberg adalah Docker-based API yang menggunakan headless Chromium untuk render HTML → PDF. Chromium mengeksekusi JavaScript penuh, mendukung semua CSS3, dan render Chart.js dengan sempurna — identik dengan tampilan browser.

---

## Alternatif yang Ditolak

| Alternatif | Alasan Ditolak |
|---|---|
| **Tetap dompdf** | Tidak bisa eksekusi JavaScript → Chart.js tidak jalan. Tidak ada workaround yang clean. |
| **WeasyPrint** | Tidak mendukung JavaScript — masalah yang sama dengan dompdf. |
| **Browsershot (spatie/browsershot)** | Membutuhkan Node.js + Puppeteer di dalam container `app` — menambah dependency kompleks di image PHP. Gotenberg lebih clean karena browser dikelola terpisah. |
| **Cloudflare Browser Rendering driver** | Data laporan RS bersifat medis dan sensitif. Mengirim HTML laporan ke server Cloudflare pihak ketiga tidak dapat dijustifikasi secara compliance. |
| **Custom Node.js microservice** | Menulis ulang Gotenberg dari nol tanpa benefit tambahan. Over-engineering untuk skala SIMUTU (satu RS, puluhan user). |
| **QuickChart.io API** | External dependency per chart — latency per request, rate limit, data indikator keluar ke server pihak ketiga. |

---

## Detail Implementasi

### Package

```bash
# Hapus dompdf lama
composer remove barryvdh/laravel-dompdf

# Install spatie/laravel-pdf
composer require spatie/laravel-pdf
```

### Konfigurasi driver di `config/pdf.php`

```php
'default' => env('PDF_DRIVER', 'gotenberg'),

'drivers' => [
    'gotenberg' => [
        'driver' => 'gotenberg',
        'url' => env('GOTENBERG_URL', 'http://gotenberg:3000'),
    ],
],
```

### Docker service — tambah ke `docker-compose.yml`

```yaml
gotenberg:
  image: gotenberg/gotenberg:8
  restart: unless-stopped
  # Tidak perlu port binding ke host — hanya diakses internal dari service `app`
  # Service `app` reach Gotenberg via http://gotenberg:3000
```

### Penggunaan di `ExportLaporanPdfJob`

```php
use Spatie\LaravelPdf\Facades\Pdf;

// Render Blade view → PDF via Gotenberg (headless Chromium)
// Chart.js di dalam Blade view akan dieksekusi penuh
Pdf::view('exports.laporan-unit', $data)
    ->format('a4')
    ->save($path); // Simpan ke storage/app/private/ (local — R2 dibatalkan, lihat ADR-006)
```

Queue integration menggunakan `saveQueued()` (built-in `spatie/laravel-pdf v2`) — konsisten dengan ADR-002 (export via queue `exports`).

### Tanda tangan digital

Dengan Gotenberg (Chromium), CSS `mix-blend-mode: multiply` berjalan native di render engine — tidak perlu preprocessing gambar TTD lagi. Cukup tambahkan CSS di Blade template:

```css
.signature-image {
    mix-blend-mode: multiply;
}
```

---

## Dampak ke Dokumen Lain

| Dokumen | Perubahan |
|---|---|
| `docs/ops/tech-stack.md` | Hapus section `barryvdh/laravel-dompdf`, tambah section `spatie/laravel-pdf` + `Gotenberg` |
| `docs/ops/operations.md` | Tambah `gotenberg` ke daftar Docker services |
| `CLAUDE.md` | Update tabel Tech Stack: ganti `barryvdh/laravel-dompdf` → `spatie/laravel-pdf` |

---

## Trade-off

| Aspek | Dampak |
|---|---|
| **Docker service tambahan** | +1 container (`gotenberg:8`) di docker-compose. Ringan — default image ~500MB, konsumsi RAM minimal saat idle. |
| **Tidak ada perubahan kode aplikasi** | Semua logika export, Queue, penyimpanan file tetap sama. Hanya driver yang ganti. |
| **Render time sedikit lebih lambat** | Headless Chromium lebih lambat dari dompdf murni PHP (~1–3 detik vs <1 detik untuk dokumen sederhana). Tidak masalah karena export sudah di-queue background. |
| **Chart.js jalan penuh** | Bar chart, Line chart, semua chart PRD Section 10 bisa dirender. |
| **Full CSS3 support** | Flexbox, Grid, mix-blend-mode, custom fonts — semua jalan. |

---

## Lihat Juga

| Dokumen | Relevansi |
|---|---|
| [ADR-002](002-queue-vs-synchronous-operations.md) | Export via queue `exports` — tidak berubah. `spatie/laravel-pdf` mendukung `saveQueued()` native. |
| [ADR-006](006-file-storage-local.md) | File PDF hasil export disimpan ke local storage — tidak berubah. |
| [ADR-008](008-software-engineering-principles.md) | `ExportLaporanPdfJob` tetap dibungkus `DB::transaction()` — tidak berubah. |
| [ADR-009](009-global-period-context-admin-analytics.md) | Konteks periode laporan dipass ke Blade view — tidak berubah. |
