# Fonnte Integration Overhaul Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Align the WA notification system with Fonnte's actual API — proper delivery tracking, status webhook, cancel window dengan delete-message, validasi nomor, auto circuit breaker via device webhook, dan real quota dari Fonnte.

**Architecture:** Semua Fonnte HTTP calls dipindah ke `FonnteApiService`. `WaSendLog` ditambah `fonnte_message_id` untuk korelasi webhook. Dua webhook endpoint baru (`/webhook/fonnte/{secret}/status` dan `/webhook/fonnte/{secret}/device`) menerima callback dari Fonnte. `WaQuotaService` diganti dari Redis self-counter ke polling `/device` Fonnte dengan cache. Cancel action di log page memanggil `/delete-message` Fonnte.

**Tech Stack:** Laravel 13, Filament v5, Redis (cache only), Fonnte REST API (api.fonnte.com), PHPUnit

---

## File Map

**Baru:**
- `app/Services/FonnteApiService.php` — semua Fonnte HTTP calls
- `app/Http/Controllers/FonnteWebhookController.php` — webhook status + device
- `database/migrations/2026_06_06_120000_add_fonnte_fields_to_wa_send_logs.php`
- `app/Console/Commands/SetupFonnteWebhooks.php` — artisan command register webhooks
- `tests/Feature/FonnteApiServiceTest.php`
- `tests/Feature/FonnteWebhookTest.php`
- `tests/Feature/WaCancelTest.php`

**Dimodifikasi:**
- `app/Jobs/SendWaMessageJob.php` — pakai FonnteApiService, simpan fonnte_message_id, status `queued`, tambah `typing`
- `app/Services/WaNotificationService.php` — batch validate sebelum dispatch
- `app/Services/WaQuotaService.php` — real quota dari Fonnte `/device`
- `app/Models/WaSendLog.php` — tambah `fonnte_message_id` ke fillable
- `app/Filament/Admin/Pages/WaNotificationLog.php` — cancel action, tambah status `queued` dan `cancelled`
- `routes/web.php` — webhook routes tanpa CSRF
- `config/services.php` — tambah `webhook_secret`
- `.env.example` — tambah `FONNTE_WEBHOOK_SECRET`

---

## Task 1: FonnteApiService

**Files:**
- Create: `app/Services/FonnteApiService.php`
- Create: `tests/Feature/FonnteApiServiceTest.php`

- [ ] **Step 1.1: Tulis failing tests**

```php
<?php

namespace Tests\Feature;

use App\Services\FonnteApiService;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class FonnteApiServiceTest extends TestCase
{
    private FonnteApiService $service;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.fonnte.token' => 'test-token']);
        $this->service = new FonnteApiService();
    }

    public function test_send_returns_response_array(): void
    {
        Http::fake([
            'api.fonnte.com/send' => Http::response([
                'status'    => true,
                'id'        => ['12345'],
                'process'   => 'pending',
                'detail'    => 'success! message in queue',
                'requestid' => 9999,
                'target'    => ['628123456789'],
            ]),
        ]);

        $result = $this->service->send('628123456789', 'Hello');

        $this->assertTrue($result['status']);
        $this->assertEquals(['12345'], $result['id']);
        Http::assertSent(fn ($req) =>
            $req->url() === 'https://api.fonnte.com/send'
            && $req->header('Authorization')[0] === 'test-token'
            && $req['typing'] === true
            && $req['countryCode'] === '62'
        );
    }

    public function test_delete_message_returns_true_on_success(): void
    {
        Http::fake([
            'api.fonnte.com/delete-message' => Http::response(['status' => true]),
        ]);

        $result = $this->service->deleteMessage('12345');

        $this->assertTrue($result);
        Http::assertSent(fn ($req) => $req['id'] === '12345');
    }

    public function test_delete_message_returns_false_on_failure(): void
    {
        Http::fake([
            'api.fonnte.com/delete-message' => Http::response([
                'status' => false,
                'reason' => 'cannot delete message with status processing',
            ]),
        ]);

        $result = $this->service->deleteMessage('12345');

        $this->assertFalse($result);
    }

    public function test_validate_numbers_returns_registered_and_not_registered(): void
    {
        Http::fake([
            'api.fonnte.com/validate' => Http::response([
                'status'         => true,
                'registered'     => ['628123456789'],
                'not_registered' => ['628999999999'],
            ]),
        ]);

        $result = $this->service->validateNumbers(['628123456789', '628999999999']);

        $this->assertEquals(['628123456789'], $result['registered']);
        $this->assertEquals(['628999999999'], $result['not_registered']);
    }

    public function test_get_device_profile_returns_quota_and_status(): void
    {
        Http::fake([
            'api.fonnte.com/device' => Http::response([
                'status'        => true,
                'device'        => '628123456789',
                'device_status' => 'connect',
                'quota'         => '750',
                'name'          => 'SIMUTU',
                'package'       => 'Reguler',
                'expired'       => '18 November 2029',
                'messages'      => 50,
            ]),
        ]);

        $result = $this->service->getDeviceProfile();

        $this->assertTrue($result['status']);
        $this->assertEquals('750', $result['quota']);
        $this->assertEquals('connect', $result['device_status']);
    }
}
```

- [ ] **Step 1.2: Jalankan tests — pastikan FAIL**

```bash
php artisan test --compact tests/Feature/FonnteApiServiceTest.php
```

Expected: FAIL — `FonnteApiService` not found.

- [ ] **Step 1.3: Buat FonnteApiService**

```php
<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Support\Facades\Http;

class FonnteApiService
{
    private const BASE = 'https://api.fonnte.com';

    private function headers(): array
    {
        return ['Authorization' => config('services.fonnte.token', '')];
    }

    public function send(string $target, string $message, array $options = []): array
    {
        $response = Http::timeout(15)
            ->withHeaders($this->headers())
            ->post(self::BASE . '/send', array_merge([
                'target'      => $target,
                'message'     => $message,
                'countryCode' => '62',
                'typing'      => true,
            ], $options));

        return $response->json() ?? [];
    }

    public function deleteMessage(string $messageId): bool
    {
        $response = Http::timeout(15)
            ->withHeaders($this->headers())
            ->post(self::BASE . '/delete-message', ['id' => $messageId]);

        return $response->json('status') === true;
    }

    public function validateNumbers(array $phones): array
    {
        $response = Http::timeout(30)
            ->withHeaders($this->headers())
            ->post(self::BASE . '/validate', [
                'target'      => implode(',', $phones),
                'countryCode' => '62',
            ]);

        return [
            'registered'     => $response->json('registered') ?? [],
            'not_registered' => $response->json('not_registered') ?? [],
        ];
    }

    public function getDeviceProfile(): array
    {
        $response = Http::timeout(15)
            ->withHeaders($this->headers())
            ->post(self::BASE . '/device');

        return $response->json() ?? [];
    }

    public function updateDevice(array $params): bool
    {
        $response = Http::timeout(15)
            ->withHeaders($this->headers())
            ->post(self::BASE . '/update-device', $params);

        return $response->json('status') === true;
    }
}
```

- [ ] **Step 1.4: Jalankan tests — pastikan PASS**

```bash
php artisan test --compact tests/Feature/FonnteApiServiceTest.php
```

- [ ] **Step 1.5: Format dan commit**

```bash
vendor/bin/pint --dirty --format agent
git add app/Services/FonnteApiService.php tests/Feature/FonnteApiServiceTest.php
git commit -m "feat(wa): add FonnteApiService — wraps all Fonnte API calls"
```

---

## Task 2: Migration — fonnte_message_id + status baru

**Files:**
- Create: `database/migrations/2026_06_06_120000_add_fonnte_fields_to_wa_send_logs.php`
- Modify: `app/Models/WaSendLog.php`

- [ ] **Step 2.1: Buat migration**

```bash
php artisan make:migration add_fonnte_fields_to_wa_send_logs --no-interaction
```

Isi file migration yang dibuat:

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('wa_send_logs', function (Blueprint $table) {
            $table->string('fonnte_message_id')->nullable()->after('id');
            $table->index('fonnte_message_id');
        });
    }

    public function down(): void
    {
        Schema::table('wa_send_logs', function (Blueprint $table) {
            $table->dropIndex(['fonnte_message_id']);
            $table->dropColumn('fonnte_message_id');
        });
    }
};
```

- [ ] **Step 2.2: Jalankan migration**

```bash
php artisan migrate --no-interaction
```

Expected: `Running migrations... 2026_06_06_120000_add_fonnte_fields_to_wa_send_logs ... DONE`

- [ ] **Step 2.3: Update WaSendLog fillable**

Di `app/Models/WaSendLog.php`, update attribute `#[Fillable]`:

```php
#[Fillable(['wa_notification_rule_id', 'unit_id', 'recipient_phone', 'recipient_name', 'message_sent', 'status',
            'error_message', 'sent_at', 'is_test', 'forced_send', 'retried_from_log_id', 'fonnte_message_id'])]
```

- [ ] **Step 2.4: Commit**

```bash
vendor/bin/pint --dirty --format agent
git add database/migrations/ app/Models/WaSendLog.php
git commit -m "feat(wa): add fonnte_message_id to wa_send_logs"
```

---

## Task 3: Update SendWaMessageJob

Ubah job untuk: pakai FonnteApiService, simpan `fonnte_message_id`, status `queued` setelah Fonnte accept, hapus handling HTTP 429 yang tidak ada di Fonnte docs.

**Files:**
- Modify: `app/Jobs/SendWaMessageJob.php`

- [ ] **Step 3.1: Ganti isi SendWaMessageJob**

```php
<?php

namespace App\Jobs;

use App\Models\WaSendLog;
use App\Services\FonnteApiService;
use App\Services\WaQuotaService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\PreparesForDispatch;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Redis;

class SendWaMessageJob implements ShouldQueue, PreparesForDispatch
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public array $backoff = [10, 60, 300];

    public function __construct(
        public readonly int $logId,
        public readonly string $phone,
        public readonly string $message,
    ) {
        $this->onQueue('wa');
    }

    public function prepareForDispatch(): bool
    {
        if (empty($this->phone) || empty($this->message)) {
            return false;
        }

        return WaSendLog::where('id', $this->logId)->exists();
    }

    public function handle(FonnteApiService $fonnte, WaQuotaService $quotaService): void
    {
        $log = WaSendLog::find($this->logId);

        if (! $log) {
            return;
        }

        try {
            $result = $fonnte->send($this->phone, $this->message);
        } catch (ConnectionException $e) {
            $log->update(['status' => 'failed', 'error_message' => 'connection_error: ' . $e->getMessage()]);
            throw $e;
        }

        if (! $log->is_test) {
            $quotaService->increment();
        }

        if ($result['status'] === true) {
            $fonnteId = $result['id'][0] ?? null;

            $log->update([
                'status'            => 'queued',
                'fonnte_message_id' => $fonnteId,
                'sent_at'           => now(),
            ]);

            if (! $log->is_test) {
                $cooldownSeconds = (int) \App\Models\Setting::get(\App\Enums\SettingKey::WaCooldownHours) * 3600;
                Redis::setex("wa_cooldown:{$this->phone}", $cooldownSeconds, '1');
            }
        } else {
            $errorMsg = $result['reason'] ?? 'unknown_error';
            $log->update(['status' => 'failed', 'error_message' => $errorMsg]);
            throw new \RuntimeException("Fonnte error: {$errorMsg}");
        }
    }
}
```

> **Catatan:** `FonnteRateLimitException` tidak lagi dipakai — Fonnte tidak return 429. Hapus file `app/Exceptions/FonnteRateLimitException.php` jika ada.

- [ ] **Step 3.2: Hapus FonnteRateLimitException jika ada**

```bash
ls app/Exceptions/FonnteRateLimitException.php 2>/dev/null && rm app/Exceptions/FonnteRateLimitException.php || echo "tidak ada"
```

- [ ] **Step 3.3: Jalankan test suite yang ada untuk WA**

```bash
php artisan test --compact --filter=WaSend
```

Expected: PASS (atau update test yang fail karena perubahan ini).

- [ ] **Step 3.4: Commit**

```bash
vendor/bin/pint --dirty --format agent
git add app/Jobs/SendWaMessageJob.php
git commit -m "feat(wa): use FonnteApiService in job, store fonnte_message_id, status queued"
```

---

## Task 4: Batch validate sebelum dispatch

Sebelum dispatch job ke queue, validasi semua nomor ke Fonnte. Nomor tidak terdaftar di WA langsung dicatat failed, tidak di-dispatch.

**Files:**
- Modify: `app/Services/WaNotificationService.php`
- Create: `tests/Feature/WaValidateBeforeDispatchTest.php`

- [ ] **Step 4.1: Tulis failing test**

```php
<?php

namespace Tests\Feature;

use App\Enums\WaEventType;
use App\Jobs\SendWaMessageJob;
use App\Models\Unit;
use App\Models\User;
use App\Models\WaNotificationRule;
use App\Models\WaSendLog;
use App\Models\WaTemplate;
use App\Services\FonnteApiService;
use App\Services\WaNotificationService;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class WaValidateBeforeDispatchTest extends TestCase
{
    public function test_unregistered_numbers_are_not_dispatched(): void
    {
        Queue::fake();

        $unit = Unit::factory()->create();
        $user = User::factory()->create(['phone_number' => '08123456789', 'wa_opt_out' => false]);
        $unit->users()->attach($user);
        $unit->update(['pic_user_id' => $user->id]);

        $template = WaTemplate::factory()->create([
            'event_type' => WaEventType::SubmissionLocked->value,
            'body'       => 'Halo {{nama}}',
            'is_active'  => true,
        ]);
        WaNotificationRule::factory()->create([
            'wa_template_id' => $template->id,
            'is_active'      => true,
            'recipients'     => ['type' => 'pic'],
            'conditions'     => [],
        ]);

        $this->mock(FonnteApiService::class, function ($mock) {
            $mock->shouldReceive('validateNumbers')
                ->once()
                ->andReturn([
                    'registered'     => [],
                    'not_registered' => ['628123456789'],
                ]);
        });

        config(['services.fonnte.token' => 'test-token']);

        app(WaNotificationService::class)->dispatchForUnit(
            WaEventType::SubmissionLocked,
            $unit,
            ['nama' => 'Budi'],
        );

        Queue::assertNothingPushed();
        $this->assertDatabaseHas('wa_send_logs', [
            'status'        => 'failed',
            'error_message' => 'not_registered_wa',
        ]);
    }
}
```

- [ ] **Step 4.2: Jalankan — pastikan FAIL**

```bash
php artisan test --compact tests/Feature/WaValidateBeforeDispatchTest.php
```

- [ ] **Step 4.3: Update WaNotificationService — tambah batch validate**

Di `WaNotificationService.php`, tambah method `batchValidate` dan panggil di `dispatchForUnit` sebelum loop dispatch:

Tambah use statement di atas:
```php
use App\Services\FonnteApiService;
```

Tambah parameter ke constructor:
```php
public function __construct(
    private readonly LaporanService $laporanService,
    private readonly WaQuotaService $quotaService,
    private readonly FonnteApiService $fonnte,
) {}
```

Tambah method baru setelah `dispatchForUnit`:
```php
private function batchValidate(array $resolvedRecipients): array
{
    $phones = collect($resolvedRecipients)
        ->filter(fn ($r) => $r['error'] === null && ! empty($r['user']?->phone_number))
        ->map(fn ($r) => $this->normalizePhone($r['user']->phone_number))
        ->filter()
        ->unique()
        ->values()
        ->all();

    if (empty($phones)) {
        return [];
    }

    try {
        $result = $this->fonnte->validateNumbers($phones);
        return $result['not_registered'] ?? [];
    } catch (\Throwable) {
        return [];
    }
}
```

Di dalam `dispatchForUnit`, setelah loop `resolveRecipients`, tambah validate sebelum `processRecipient`:

```php
// Kumpulkan semua recipients dari semua rules
$allRecipientsByRule = [];
foreach ($rules as $rule) {
    $allRecipientsByRule[$rule->id] = $this->resolveRecipients($rule, $unit);
}

// Batch validate semua nomor sekaligus
$flatRecipients = collect($allRecipientsByRule)->flatten(1)->all();
$unregistered = $this->batchValidate($flatRecipients);

$dispatchIndex = $baseIndex;
foreach ($rules as $rule) {
    foreach ($allRecipientsByRule[$rule->id] as $recipient) {
        $phone = $recipient['user'] ? $this->normalizePhone($recipient['user']->phone_number ?? '') : null;

        if ($phone && in_array($phone, $unregistered, true)) {
            WaSendLog::create([
                'wa_notification_rule_id' => $rule->id,
                'unit_id'                => $unit->id,
                'recipient_phone'        => $phone,
                'recipient_name'         => $recipient['user']->name,
                'message_sent'           => null,
                'status'                 => 'failed',
                'error_message'          => 'not_registered_wa',
            ]);
            continue;
        }

        $this->processRecipient($rule, $unit, $recipient, $context, $dispatchIndex);
        $dispatchIndex++;
    }
}
```

Dan hapus loop lama:
```php
// HAPUS ini:
$dispatchIndex = $baseIndex;
foreach ($rules as $rule) {
    $recipients = $this->resolveRecipients($rule, $unit);

    foreach ($recipients as $recipient) {
        $this->processRecipient($rule, $unit, $recipient, $context, $dispatchIndex);
        $dispatchIndex++;
    }
}
```

- [ ] **Step 4.4: Update `humanError` di WaNotificationLog**

Di `app/Filament/Admin/Pages/WaNotificationLog.php`, tambah case baru di `humanError()`:

```php
str_starts_with($errorMessage, 'not_registered_wa') => 'Nomor tidak terdaftar di WhatsApp.',
```

- [ ] **Step 4.5: Jalankan test — PASS**

```bash
php artisan test --compact tests/Feature/WaValidateBeforeDispatchTest.php
```

- [ ] **Step 4.6: Commit**

```bash
vendor/bin/pint --dirty --format agent
git add app/Services/WaNotificationService.php app/Filament/Admin/Pages/WaNotificationLog.php tests/Feature/WaValidateBeforeDispatchTest.php
git commit -m "feat(wa): batch validate WA numbers before dispatch, skip not_registered"
```

---

## Task 5: Webhook endpoints — status & device

**Files:**
- Create: `app/Http/Controllers/FonnteWebhookController.php`
- Modify: `routes/web.php`
- Modify: `config/services.php`
- Create: `tests/Feature/FonnteWebhookTest.php`

- [ ] **Step 5.1: Tambah webhook_secret ke config/services.php**

Di `config/services.php`, dalam array `fonnte`:

```php
'fonnte' => [
    'token'          => env('FONNTE_TOKEN'),
    'url'            => 'https://api.fonnte.com/send',
    'webhook_secret' => env('FONNTE_WEBHOOK_SECRET', ''),
],
```

- [ ] **Step 5.2: Tambah FONNTE_WEBHOOK_SECRET ke .env.example**

Tambahkan di bagian bawah `.env.example`:

```
FONNTE_WEBHOOK_SECRET=
```

Dan set value di `.env` lokal:
```bash
php -r "echo bin2hex(random_bytes(16));" 
# copy hasilnya ke .env sebagai FONNTE_WEBHOOK_SECRET=<hasil>
```

- [ ] **Step 5.3: Tulis failing tests**

```php
<?php

namespace Tests\Feature;

use App\Models\WaSendLog;
use Illuminate\Support\Facades\Redis;
use Tests\TestCase;

class FonnteWebhookTest extends TestCase
{
    private string $secret = 'test-secret-abc123';

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.fonnte.webhook_secret' => $this->secret]);
    }

    public function test_status_webhook_updates_log_to_sent(): void
    {
        $log = WaSendLog::factory()->create([
            'status'            => 'queued',
            'fonnte_message_id' => '80367170',
        ]);

        $response = $this->postJson("/webhook/fonnte/{$this->secret}/status", [
            'id'     => '80367170',
            'status' => 'sent',
            'device' => '628123456789',
        ]);

        $response->assertOk();
        $this->assertDatabaseHas('wa_send_logs', [
            'id'     => $log->id,
            'status' => 'sent',
        ]);
    }

    public function test_status_webhook_updates_log_to_failed(): void
    {
        $log = WaSendLog::factory()->create([
            'status'            => 'queued',
            'fonnte_message_id' => '80367171',
        ]);

        $this->postJson("/webhook/fonnte/{$this->secret}/status", [
            'id'     => '80367171',
            'status' => 'failed',
            'device' => '628123456789',
        ]);

        $this->assertDatabaseHas('wa_send_logs', [
            'id'     => $log->id,
            'status' => 'failed',
        ]);
    }

    public function test_status_webhook_returns_403_for_wrong_secret(): void
    {
        $this->postJson('/webhook/fonnte/wrong-secret/status', [
            'id'     => '80367170',
            'status' => 'sent',
        ])->assertForbidden();
    }

    public function test_device_webhook_sets_circuit_open_on_disconnect(): void
    {
        Redis::del('wa_circuit_open');

        $this->postJson("/webhook/fonnte/{$this->secret}/device", [
            'device'    => '628123456789',
            'status'    => 'disconnect',
            'timestamp' => now()->timestamp,
            'reason'    => 'logged out',
        ])->assertOk();

        $this->assertTrue((bool) Redis::exists('wa_circuit_open'));
    }

    public function test_device_webhook_clears_circuit_on_connect(): void
    {
        Redis::set('wa_circuit_open', '1');

        $this->postJson("/webhook/fonnte/{$this->secret}/device", [
            'device'    => '628123456789',
            'status'    => 'connect',
            'timestamp' => now()->timestamp,
        ])->assertOk();

        $this->assertFalse((bool) Redis::exists('wa_circuit_open'));
    }
}
```

- [ ] **Step 5.4: Jalankan — pastikan FAIL**

```bash
php artisan test --compact tests/Feature/FonnteWebhookTest.php
```

- [ ] **Step 5.5: Buat FonnteWebhookController**

```php
<?php

namespace App\Http\Controllers;

use App\Models\WaSendLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Redis;

class FonnteWebhookController extends Controller
{
    public function status(Request $request, string $secret): JsonResponse
    {
        if ($secret !== config('services.fonnte.webhook_secret')) {
            return response()->json(['ok' => false], 403);
        }

        $messageId = $request->input('id');
        $status    = $request->input('status');

        if (! $messageId || ! $status) {
            return response()->json(['ok' => true]);
        }

        $mapped = match ($status) {
            'sent'            => 'sent',
            'failed',
            'invalid'         => 'failed',
            'pending',
            'processing',
            'waiting'         => 'queued',
            'expired'         => 'failed',
            'url unreachable' => 'failed',
            default           => null,
        };

        if (! $mapped) {
            return response()->json(['ok' => true]);
        }

        $updates = ['status' => $mapped];

        if ($mapped === 'sent') {
            $updates['sent_at'] = now();
        } elseif (in_array($status, ['failed', 'invalid', 'expired', 'url unreachable'], true)) {
            $updates['error_message'] = $status;
        }

        WaSendLog::where('fonnte_message_id', $messageId)->update($updates);

        return response()->json(['ok' => true]);
    }

    public function device(Request $request, string $secret): JsonResponse
    {
        if ($secret !== config('services.fonnte.webhook_secret')) {
            return response()->json(['ok' => false], 403);
        }

        $status = $request->input('status');
        $reason = $request->input('reason', '');

        if ($status === 'disconnect') {
            Redis::set('wa_circuit_open', '1');
            Log::warning("Fonnte device disconnected. Reason: {$reason}");
        } elseif ($status === 'connect') {
            Redis::del('wa_circuit_open');
            Log::info('Fonnte device reconnected — circuit breaker cleared.');
        }

        return response()->json(['ok' => true]);
    }
}
```

- [ ] **Step 5.6: Tambah routes ke routes/web.php**

Di bagian bawah `routes/web.php`, tambahkan:

```php
// Fonnte webhooks — no CSRF, no auth
Route::withoutMiddleware(\Illuminate\Foundation\Http\Middleware\VerifyCsrfToken::class)
    ->prefix('webhook/fonnte/{secret}')
    ->controller(\App\Http\Controllers\FonnteWebhookController::class)
    ->group(function () {
        Route::post('status', 'status')->name('webhook.fonnte.status');
        Route::post('device', 'device')->name('webhook.fonnte.device');
    });
```

- [ ] **Step 5.7: Jalankan tests — PASS**

```bash
php artisan test --compact tests/Feature/FonnteWebhookTest.php
```

- [ ] **Step 5.8: Commit**

```bash
vendor/bin/pint --dirty --format agent
git add app/Http/Controllers/FonnteWebhookController.php routes/web.php config/services.php .env.example tests/Feature/FonnteWebhookTest.php
git commit -m "feat(wa): webhook endpoints for Fonnte status + device with auto circuit breaker"
```

---

## Task 6: Real quota dari Fonnte /device

Ganti Redis self-counter dengan polling Fonnte `/device` yang di-cache 5 menit. Tetap pakai Redis counter sebagai fallback jika Fonnte tidak bisa dihubungi.

**Files:**
- Modify: `app/Services/WaQuotaService.php`

- [ ] **Step 6.1: Update WaQuotaService**

```php
<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\SettingKey;
use App\Enums\WaEventType;
use App\Models\Setting;
use Illuminate\Support\Facades\Cache;

class WaQuotaService
{
    private const TIER_1 = [
        WaEventType::RevisionRequestSubmitted,
        WaEventType::SubmissionLocked,
    ];

    private const TIER_2_MIN_REMAINING = 50;

    private const DEVICE_CACHE_TTL = 300; // 5 menit

    public function __construct(private readonly FonnteApiService $fonnte) {}

    public function remaining(): int
    {
        $fonnteRemaining = $this->fonnteQuota();

        if ($fonnteRemaining !== null) {
            return max(0, min($fonnteRemaining, $this->softCapRemaining()));
        }

        return $this->softCapRemaining();
    }

    private function fonnteQuota(): ?int
    {
        return Cache::remember('fonnte_device_quota', self::DEVICE_CACHE_TTL, function () {
            try {
                $profile = $this->fonnte->getDeviceProfile();

                if (($profile['status'] ?? false) === true) {
                    return (int) ($profile['quota'] ?? 0);
                }
            } catch (\Throwable) {
                // Fonnte unreachable — fallback ke soft cap
            }

            return null;
        });
    }

    // Redis counter tetap dipakai untuk increment tracking (analytics)
    public function redisKey(): string
    {
        return 'wa_quota:'.now()->format('Y-m');
    }

    public function increment(): void
    {
        \Illuminate\Support\Facades\Redis::incr($this->redisKey());
        $ttl = now()->endOfMonth()->addDays(3)->timestamp - now()->timestamp;
        \Illuminate\Support\Facades\Redis::expire($this->redisKey(), $ttl);

        // Invalidate cache quota Fonnte agar next check fresh
        Cache::forget('fonnte_device_quota');
    }

    public function used(): int
    {
        return (int) (\Illuminate\Support\Facades\Redis::get($this->redisKey()) ?? 0);
    }

    public function cap(): int
    {
        return (int) Setting::get(SettingKey::WaMonthlyCap);
    }

    private function softCapRemaining(): int
    {
        return max(0, $this->cap() - $this->used());
    }

    public function isAllowed(WaEventType $event): bool
    {
        if (in_array($event, self::TIER_1, strict: true)) {
            return true;
        }

        return $this->remaining() > self::TIER_2_MIN_REMAINING;
    }

    public function isWarning(): bool
    {
        return $this->remaining() <= (int) Setting::get(SettingKey::WaQuotaWarningThreshold);
    }

    public function isCritical(): bool
    {
        return $this->remaining() <= self::TIER_2_MIN_REMAINING;
    }
}
```

- [ ] **Step 6.2: Jalankan test suite WA**

```bash
php artisan test --compact --filter=Wa
```

Expected: PASS. Jika ada test yang inject `WaQuotaService` tanpa constructor args, update untuk inject `FonnteApiService` juga.

- [ ] **Step 6.3: Commit**

```bash
vendor/bin/pint --dirty --format agent
git add app/Services/WaQuotaService.php
git commit -m "feat(wa): WaQuotaService uses real Fonnte device quota with 5-min cache"
```

---

## Task 7: Cancel action di WaNotificationLog

Tambah tombol "Batalkan" untuk log status `pending` dan `queued`. Untuk `queued` (sudah di Fonnte), panggil `/delete-message` API. Untuk `pending` (masih di Laravel queue), langsung update status.

**Files:**
- Modify: `app/Filament/Admin/Pages/WaNotificationLog.php`
- Create: `tests/Feature/WaCancelTest.php`

- [ ] **Step 7.1: Tulis failing test**

```php
<?php

namespace Tests\Feature;

use App\Filament\Admin\Pages\WaNotificationLog;
use App\Models\User;
use App\Models\WaSendLog;
use App\Services\FonnteApiService;
use Livewire\Livewire;
use Tests\TestCase;

class WaCancelTest extends TestCase
{
    public function test_admin_can_cancel_pending_log(): void
    {
        $admin = User::factory()->create()->assignRole('admin');
        $log = WaSendLog::factory()->create([
            'status'            => 'pending',
            'fonnte_message_id' => null,
        ]);

        Livewire::actingAs($admin)
            ->test(WaNotificationLog::class)
            ->callTableAction('cancel', $log);

        $this->assertDatabaseHas('wa_send_logs', [
            'id'     => $log->id,
            'status' => 'cancelled',
        ]);
    }

    public function test_admin_can_cancel_queued_log_and_calls_fonnte_delete(): void
    {
        $admin = User::factory()->create()->assignRole('admin');
        $log = WaSendLog::factory()->create([
            'status'            => 'queued',
            'fonnte_message_id' => '80367170',
        ]);

        $this->mock(FonnteApiService::class, function ($mock) {
            $mock->shouldReceive('deleteMessage')
                ->once()
                ->with('80367170')
                ->andReturn(true);
        });

        Livewire::actingAs($admin)
            ->test(WaNotificationLog::class)
            ->callTableAction('cancel', $log);

        $this->assertDatabaseHas('wa_send_logs', [
            'id'     => $log->id,
            'status' => 'cancelled',
        ]);
    }
}
```

- [ ] **Step 7.2: Jalankan — pastikan FAIL**

```bash
php artisan test --compact tests/Feature/WaCancelTest.php
```

- [ ] **Step 7.3: Update WaNotificationLog**

Tambah use statement:
```php
use App\Services\FonnteApiService;
```

Tambah action `cancel` di `->recordActions([...])`, setelah action `retry`:

```php
Action::make('cancel')
    ->label('Batalkan')
    ->icon('heroicon-o-x-circle')
    ->color('danger')
    ->requiresConfirmation()
    ->modalHeading('Batalkan Pengiriman?')
    ->modalDescription(fn ($record) => "Pesan ke {$record->recipient_name} ({$record->recipient_phone}) akan dibatalkan dan tidak akan dikirim.")
    ->visible(fn ($record) => in_array($record->status, ['pending', 'queued'], true))
    ->action(function ($record) {
        if ($record->status === 'queued' && $record->fonnte_message_id) {
            app(FonnteApiService::class)->deleteMessage($record->fonnte_message_id);
        }

        $record->update(['status' => 'cancelled']);

        Notification::make()
            ->title('Pengiriman dibatalkan.')
            ->success()
            ->send();
    }),
```

Tambah juga status `queued` dan `cancelled` di kolom status dan filter:

Di `formatStateUsing` kolom status:
```php
$state === 'queued'     => 'Dikirim ke WA',
$state === 'cancelled'  => 'Dibatalkan',
```

Di `color`:
```php
$state === 'queued'    => 'info',
$state === 'cancelled' => 'gray',
```

Di filter options:
```php
'queued'    => 'Dikirim ke WA',
'cancelled' => 'Dibatalkan',
```

- [ ] **Step 7.4: Jalankan tests — PASS**

```bash
php artisan test --compact tests/Feature/WaCancelTest.php
```

- [ ] **Step 7.5: Commit**

```bash
vendor/bin/pint --dirty --format agent
git add app/Filament/Admin/Pages/WaNotificationLog.php tests/Feature/WaCancelTest.php
git commit -m "feat(wa): cancel action for pending/queued logs, calls Fonnte delete-message"
```

---

## Task 8: Artisan command — daftarkan webhook URLs ke Fonnte

**Files:**
- Create: `app/Console/Commands/SetupFonnteWebhooks.php`

- [ ] **Step 8.1: Buat command**

```bash
php artisan make:command SetupFonnteWebhooks --no-interaction
```

Isi:

```php
<?php

namespace App\Console\Commands;

use App\Services\FonnteApiService;
use Illuminate\Console\Command;

class SetupFonnteWebhooks extends Command
{
    protected $signature = 'fonnte:setup-webhooks';

    protected $description = 'Register webhook URLs ke Fonnte untuk status pesan dan status device';

    public function handle(FonnteApiService $fonnte): int
    {
        $secret = config('services.fonnte.webhook_secret');

        if (empty($secret)) {
            $this->error('FONNTE_WEBHOOK_SECRET belum diset di .env');
            return self::FAILURE;
        }

        $this->info('Mengambil profil device dari Fonnte...');
        $profile = $fonnte->getDeviceProfile();

        if (! ($profile['status'] ?? false)) {
            $this->error('Tidak bisa terhubung ke Fonnte. Cek FONNTE_TOKEN.');
            return self::FAILURE;
        }

        $deviceNumber = $profile['device'];
        $deviceName   = $profile['name'];
        $baseUrl      = rtrim(config('app.url'), '/');

        $statusUrl = "{$baseUrl}/webhook/fonnte/{$secret}/status";
        $deviceUrl = "{$baseUrl}/webhook/fonnte/{$secret}/device";

        $this->info("Device  : {$deviceName} ({$deviceNumber})");
        $this->info("Status  : {$statusUrl}");
        $this->info("Device  : {$deviceUrl}");

        $ok = $fonnte->updateDevice([
            'name'            => $deviceName,
            'device'          => $deviceNumber,
            'webhookstatus'   => $statusUrl,
            'webhookconnect'  => $deviceUrl,
        ]);

        if ($ok) {
            $this->info('Webhook berhasil didaftarkan ke Fonnte.');
            return self::SUCCESS;
        }

        $this->error('Gagal mendaftarkan webhook. Cek log untuk detail.');
        return self::FAILURE;
    }
}
```

- [ ] **Step 8.2: Test command secara manual (staging/dev)**

```bash
php artisan fonnte:setup-webhooks
```

Expected output:
```
Mengambil profil device dari Fonnte...
Device  : SIMUTU (628xxxxxxxxx)
Status  : https://your-app.com/webhook/fonnte/xxx/status
Device  : https://your-app.com/webhook/fonnte/xxx/device
Webhook berhasil didaftarkan ke Fonnte.
```

- [ ] **Step 8.3: Commit**

```bash
vendor/bin/pint --dirty --format agent
git add app/Console/Commands/SetupFonnteWebhooks.php
git commit -m "feat(wa): artisan command fonnte:setup-webhooks to register webhook URLs"
```

---

## Task 9: Update UI labels & humanError

**Files:**
- Modify: `app/Filament/Admin/Pages/WaNotificationLog.php`

- [ ] **Step 9.1: Update humanError untuk semua Fonnte error codes**

Di `humanError()`:

```php
private static function humanError(?string $errorMessage): string
{
    if (! $errorMessage) {
        return '-';
    }

    return match (true) {
        str_starts_with($errorMessage, 'no_phone_number')    => 'Nomor WA penerima belum diisi. Lengkapi di Data Pengguna.',
        str_starts_with($errorMessage, 'no_pic')             => 'Unit belum memiliki PIC. Atur PIC di Data Unit.',
        str_starts_with($errorMessage, 'not_registered_wa')  => 'Nomor tidak terdaftar di WhatsApp.',
        str_starts_with($errorMessage, 'connection_error')   => 'Tidak bisa terhubung ke WhatsApp. Pesan akan dicoba ulang otomatis.',
        $errorMessage === 'expired'                           => 'Perangkat WA terputus lebih dari 1 hari. Pesan tidak bisa dikirim ulang otomatis.',
        $errorMessage === 'invalid'                           => 'Nomor tidak valid atau tidak bisa menerima pesan.',
        $errorMessage === 'url unreachable'                   => 'File lampiran tidak bisa diakses.',
        str_starts_with($errorMessage, 'rate_limit_exceed')  => 'Batas pengiriman WhatsApp hari ini tercapai.',
        default => $errorMessage,
    };
}
```

- [ ] **Step 9.2: Jalankan test suite lengkap**

```bash
php artisan test --compact
```

Expected: semua PASS.

- [ ] **Step 9.3: Commit**

```bash
vendor/bin/pint --dirty --format agent
git add app/Filament/Admin/Pages/WaNotificationLog.php
git commit -m "feat(wa): update humanError labels for all Fonnte status codes"
```

---

## Self-Review

### Spec coverage
- [x] Store `fonnte_message_id` → Task 2 + 3
- [x] Fix status bug (queued, bukan sent) → Task 3
- [x] Cancel via `/delete-message` → Task 7
- [x] Validate nomor sebelum kirim → Task 4
- [x] Webhook status → Task 5
- [x] Webhook device / auto circuit breaker → Task 5
- [x] Real quota dari Fonnte `/device` → Task 6
- [x] `typing` param → Task 3 (dalam `FonnteApiService::send`)
- [x] Error labels Fonnte status codes → Task 9

### Potential issues
- Task 4 (`batchValidate`) melakukan HTTP call sinkron saat dispatch. Jika Fonnte tidak merespons, ada timeout 30 detik. Method sudah di-wrap dengan `try/catch` — jika gagal, validasi diskip dan dispatch tetap jalan.
- Task 6 (`WaQuotaService`) sekarang butuh `FonnteApiService` di constructor — pastikan semua test yang instantiate `WaQuotaService` secara manual di-update.
- Webhook secret harus diset sebelum `fonnte:setup-webhooks` dijalankan.
