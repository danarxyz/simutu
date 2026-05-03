# ADR-020 — Error Handling Strategy
**Tanggal:** 2026-05-01
**Status:** Accepted

---

## Konteks

Sistem error handling SIMUTU sebelumnya hampir tidak ada:
- `bootstrap/app.php` `withExceptions` kosong (`//`)
- Tidak ada `app/Exceptions/Handler.php`
- Semua job kecuali `SendWaMessageJob` tidak punya `failed()`, `$tries`, `$timeout`, atau `backoff()`
- Job gagal → Horizon retry default tanpa batas → user tidak dapat notifikasi apapun
- Log tidak punya context (siapa user, URL apa, panel mana)

---

## Keputusan

### 1. Global Exception Handler — `bootstrap/app.php`

```php
->withExceptions(function (Exceptions $exceptions): void {

    // Enrich semua log dengan context
    $exceptions->context(fn () => [
        'user_id' => auth()->id(),
        'url'     => request()->fullUrl(),
        'panel'   => request()->segment(1), // 'admin' | 'unit'
    ]);

    // Friendly 404
    $exceptions->render(function (NotFoundHttpException $e, Request $request) {
        if (!$request->expectsJson()) {
            return response()->view('errors.404', [], 404);
        }
    });

    // Friendly 500
    $exceptions->respond(function (Response $response) {
        if ($response->getStatusCode() === 500) {
            return response()->view('errors.500', [], 500);
        }
        return $response;
    });

})->create();
```

Filament v5 sudah handle exception di dalam panel — ini untuk fallback di luar panel dan log enrichment.

---

### 2. Standar Job — Wajib Semua Job Baru dan Existing

Setiap job yang punya user impact wajib implement:

```php
use Illuminate\Queue\Attributes\FailOnTimeout;
use Illuminate\Queue\Attributes\Tries;

#[Tries(3)]
#[FailOnTimeout]
class ContohJob implements ShouldQueue
{
    public int $timeout = 120;

    public function backoff(): array
    {
        return [30, 60, 120]; // detik antar retry
    }

    public function failed(?Throwable $exception): void
    {
        // 1. Kirim bell notification ke user (ADR-019)
        // 2. Update status record terkait (exports → failed, dll)
    }
}
```

---

### 3. Config Per Job

| Job | `$timeout` | `$tries` | `backoff()` | Alasan |
|-----|-----------|---------|-------------|--------|
| `ExportLaporanPdfJob` | 120s | 3 | [30, 60, 120] | Gotenberg bisa lambat |
| `ExportLaporanExcelJob` | 60s | 3 | [30, 60, 120] | Maatwebsite lebih cepat |
| `ExportPdsaPdfJob` | 120s | 3 | [30, 60, 120] | |
| `SignExportJob` *(baru)* | 60s | 3 | [30, 60, 120] | |
| `GenerateAtlRecordsJob` | 300s | 1 | — | Idempotent, retry berisiko conflict |
| `GeneratePdsaRecordsJob` | 300s | 1 | — | Idempotent, retry berisiko conflict |
| `LockSubmissionPeriodsJob` | 120s | 1 | — | Idempotent |
| `SendWaMessageJob` | 15s | 3 | [10, 30, 60] | Sudah benar ✅ |
| `CheckWaScheduleJob` | 30s | 1 | — | |

**Catatan:** `GenerateAtlRecordsJob` dan `GeneratePdsaRecordsJob` pakai `$tries = 1` karena sudah ada `catch (UniqueConstraintViolationException)` — idempotent by design. Retry hanya menambah beban tanpa manfaat.

---

### 4. `failed()` Method — Template per Tipe Job

**Export jobs** — update tabel `exports` + bell notif:
```php
public function failed(?Throwable $exception): void
{
    Export::where('id', $this->exportId)
        ->update(['status' => 'failed']);

    $user = User::find($this->userId);
    if (!$user) return;

    Notification::make()
        ->title('Export Gagal')
        ->body('File tidak berhasil diproses. Silakan coba export ulang.')
        ->danger()
        ->actions([
            NotificationAction::make('lihat')
                ->label('Buka Export History')
                ->url(/* panel-aware URL */)
        ])
        ->sendToDatabase($user);
}
```

**Generate jobs** (ATL/PDSA) — bell notif ke admin:
```php
public function failed(?Throwable $exception): void
{
    $admins = User::role('admin')->get();

    Notification::make()
        ->title('Generate ATL Gagal')
        ->body('Proses generate ATL bulanan gagal. Cek Horizon untuk detail.')
        ->danger()
        ->sendToDatabase($admins);
}
```

**Lock job** — bell notif ke admin (kritis, periode mungkin tidak terkunci):
```php
public function failed(?Throwable $exception): void
{
    $admins = User::role('admin')->get();

    Notification::make()
        ->title('Lock Periode Gagal')
        ->body('Proses penguncian periode otomatis gagal. Periksa dan kunci manual jika perlu.')
        ->danger()
        ->sendToDatabase($admins);
}
```

---

### 5. Yang Tidak Dipakai

| Solusi | Alasan tidak dipakai |
|--------|----------------------|
| Sentry / Bugsnag | Overkill untuk skala RS Prima Medika — Laravel log + Horizon UI cukup |
| Dead letter queue custom | Horizon sudah punya failed jobs UI bawaan |
| Circuit breaker | Tidak ada external API kritis yang butuh circuit breaking |
| `retryUntil()` | `$tries` + `backoff()` sudah cukup untuk kasus SIMUTU |

---

## Konsekuensi

### Positif
- Job gagal selalu terkomunikasikan ke user/admin via bell (ADR-019)
- Log punya context lengkap — debugging lebih mudah
- Timeout mencegah job zombie yang jalan selamanya
- Backoff mencegah retry storm ke Gotenberg/DB saat ada masalah

### Negatif / Tradeoff
- Semua job existing perlu diupdate — `$tries`, `$timeout`, `backoff()`, `failed()`
- Generate jobs dengan `$tries = 1` berarti kalau gagal tidak ada retry otomatis — admin harus trigger manual atau tunggu jadwal berikutnya

---

## Komponen yang Perlu Diubah

| Komponen | Perubahan |
|----------|-----------|
| `bootstrap/app.php` | Implementasi `withExceptions` — context, render 404, respond 500 |
| `resources/views/errors/404.blade.php` | Buat halaman error friendly |
| `resources/views/errors/500.blade.php` | Buat halaman error friendly |
| `ExportLaporanPdfJob` | Tambah `#[Tries(3)]`, `$timeout`, `backoff()`, `failed()` |
| `ExportLaporanExcelJob` | Tambah `#[Tries(3)]`, `$timeout`, `backoff()`, `failed()` |
| `ExportPdsaPdfJob` | Tambah `#[Tries(3)]`, `$timeout`, `backoff()`, `failed()` |
| `GenerateAtlRecordsJob` | Tambah `#[Tries(1)]`, `$timeout = 300`, `failed()` |
| `GeneratePdsaRecordsJob` | Tambah `#[Tries(1)]`, `$timeout = 300`, `failed()` |
| `LockSubmissionPeriodsJob` | Tambah `#[Tries(1)]`, `$timeout = 120`, `failed()` |
| `CheckWaScheduleJob` | Tambah `#[Tries(1)]`, `$timeout = 30` |
| `SignExportJob` *(baru)* | Implement dari awal dengan standar ini |
