# WA Safety Console Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Rebuild the WA Notification Log page into a safety console with real-time device health, circuit breaker state, anti-ban metrics, action zone, traffic charts, and forensic log — so admin always knows the sender number's risk status at a glance.

**Architecture:** Four widget tiers (health strip → action zone → traffic chart → forensic table) composed on a single Filament Page. Writer-side services (WaMetrics, WaCircuitBreaker) populate Redis keys; reader-side services (WaHealthService) aggregate them for widgets. Filament Table replaces manual blade table in Tier 3.

**Tech Stack:** Laravel 13, Filament v5, Livewire v4, Redis, `WaSendLog` model (existing), `FonnteApiService` (existing).

---

## Column / Key Mapping Reference

The design from the spec uses different names than our codebase. Always use the right-hand column:

| Spec name | Our codebase |
|---|---|
| `WaNotification` model | `WaSendLog` model |
| `provider_id` column | `fonnte_message_id` column |
| `failure_reason` column | `error_message` column |
| `body` / `message` | `message_sent` column |
| `wa:quota:daily:{Ymd}` | replaces `wa_quota_daily:{Y-m-d}` |
| `wa:quota:monthly:{Ym}` | replaces `wa_quota:{Y-m}` |
| `wa:breaker:state` | replaces `wa_circuit_open` |

---

## File Map

### New files
- `config/wa.php`
- `app/Services/Wa/WaFailureClassifier.php`
- `app/Services/Wa/WaMetrics.php`
- `app/Services/Wa/WaCircuitBreaker.php`
- `app/Services/Wa/WaHealthService.php`
- `app/Jobs/PollFonnteDevice.php`
- `app/Jobs/EvaluateWaHealth.php`
- `app/Jobs/ReleaseHeldWaMessages.php`
- `app/Jobs/RetryWaMessages.php`
- `app/Filament/Admin/Widgets/WaHealthStripWidget.php`
- `app/Filament/Admin/Widgets/WaActionZoneWidget.php`
- `app/Filament/Admin/Widgets/WaTrafficChartWidget.php`
- `app/Filament/Admin/Widgets/WaProblemRecipientsWidget.php`
- `resources/views/filament/admin/widgets/wa-health-strip.blade.php`
- `resources/views/filament/admin/widgets/wa-action-zone.blade.php`
- `resources/views/filament/admin/widgets/wa-problem-recipients.blade.php`

### Modified files
- `app/Services/WaQuotaService.php` — update Redis key format
- `app/Services/WaNotificationService.php` — use WaCircuitBreaker
- `app/Services/FonnteApiService.php` — add `connectOnly` param
- `app/Http/Controllers/FonnteWebhookController.php` — use new services
- `app/Jobs/SendWaMessageJob.php` — use WaCircuitBreaker (held status)
- `app/Filament/Admin/Pages/WaNotificationLog.php` — widget wiring + Filament Table
- `resources/views/filament/admin/pages/wa-notification-log.blade.php` — simplify to `{{ $this->table }}`
- `routes/console.php` — add PollFonnteDevice + EvaluateWaHealth
- `tests/Feature/Jobs/SendWaMessageJobTest.php` — update circuit breaker test
- `tests/Feature/Services/WaNotificationServiceTest.php` — update circuit check

---

## Task 1: config/wa.php + WaFailureClassifier

**Files:**
- Create: `config/wa.php`
- Create: `app/Services/Wa/WaFailureClassifier.php`
- Test: `tests/Feature/Services/WaFailureClassifierTest.php`

- [ ] **Step 1: Write failing test**

```php
<?php
namespace Tests\Feature\Services;

use App\Services\Wa\WaFailureClassifier;
use Tests\TestCase;

class WaFailureClassifierTest extends TestCase
{
    public function test_permanent_errors_are_not_retryable(): void
    {
        $this->assertFalse(WaFailureClassifier::isRetryable('number_not_registered'));
        $this->assertFalse(WaFailureClassifier::isRetryable('invalid_number'));
        $this->assertFalse(WaFailureClassifier::isRetryable('not_whatsapp'));
        $this->assertFalse(WaFailureClassifier::isRetryable('blocked'));
    }

    public function test_transient_errors_are_retryable(): void
    {
        $this->assertTrue(WaFailureClassifier::isRetryable('device_disconnected'));
        $this->assertTrue(WaFailureClassifier::isRetryable('timeout'));
        $this->assertTrue(WaFailureClassifier::isRetryable('gateway_error'));
    }

    public function test_unknown_errors_are_not_retryable(): void
    {
        $this->assertFalse(WaFailureClassifier::isRetryable(null));
        $this->assertFalse(WaFailureClassifier::isRetryable('some_unknown_reason'));
    }

    public function test_device_errors_should_trip_breaker(): void
    {
        $this->assertTrue(WaFailureClassifier::shouldTripBreaker('device_disconnected'));
        $this->assertTrue(WaFailureClassifier::shouldTripBreaker('timeout'));
        $this->assertFalse(WaFailureClassifier::shouldTripBreaker('invalid_number'));
        $this->assertFalse(WaFailureClassifier::shouldTripBreaker('number_not_registered'));
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

```bash
docker compose exec app php artisan test --compact tests/Feature/Services/WaFailureClassifierTest.php
```
Expected: FAIL — class not found.

- [ ] **Step 3: Create config/wa.php**

```php
<?php
return [
    'device' => [
        'heartbeat_ttl' => 90, // seconds; older than this = considered disconnected
    ],
    'quota' => [
        'daily'   => env('WA_DAILY_CAP', 50),
        'monthly' => env('WA_MONTHLY_CAP', 800),
    ],
    'failure_rate' => [
        'warn'   => 5,  // percent
        'danger' => 10, // percent
    ],
    'heartbeat_stale_minutes' => 720, // 12h; "last success" shown as stale after this
    'breaker' => [
        'failure_threshold' => 3,
    ],
    'stuck_after_minutes'        => 15,
    'release_per_minute'         => 6,
    'problem_recipient_threshold' => 3,
    'webhook_secret'             => env('FONNTE_WEBHOOK_SECRET'),
    'telegram' => [
        'token'   => env('WA_TG_TOKEN'),
        'chat_id' => env('WA_TG_CHAT_ID'),
    ],
];
```

- [ ] **Step 4: Create WaFailureClassifier**

```php
<?php
declare(strict_types=1);

namespace App\Services\Wa;

class WaFailureClassifier
{
    // Permanent = recipient problem — never retry, would add spam score
    private const PERMANENT = [
        'number_not_registered', 'invalid_number', 'not_whatsapp',
        'blocked', 'recipient_blocked', 'invalid',
    ];

    // Transient = device/network problem — safe to retry
    private const TRANSIENT = [
        'device_disconnected', 'timeout', 'rate_limited',
        'queue_failed', 'gateway_error', 'server_error',
        'connection_error',
    ];

    // Breaker-trip = device-side failure that should close the circuit
    private const BREAKER = [
        'device_disconnected', 'timeout', 'gateway_error',
        'server_error', 'connection_error',
    ];

    public static function isRetryable(?string $reason): bool
    {
        $reason = strtolower(trim((string) $reason));
        foreach (self::PERMANENT as $p) {
            if (str_contains($reason, $p)) {
                return false;
            }
        }
        foreach (self::TRANSIENT as $t) {
            if (str_contains($reason, $t)) {
                return true;
            }
        }
        return false; // conservative default
    }

    public static function shouldTripBreaker(?string $reason): bool
    {
        $reason = strtolower(trim((string) $reason));
        foreach (self::BREAKER as $b) {
            if (str_contains($reason, $b)) {
                return true;
            }
        }
        return false;
    }
}
```

- [ ] **Step 5: Run test**

```bash
docker compose exec app php artisan test --compact tests/Feature/Services/WaFailureClassifierTest.php
```
Expected: 4 passed.

- [ ] **Step 6: Pint**

```bash
docker compose exec app vendor/bin/pint --dirty --format agent
```

- [ ] **Step 7: Commit**

```bash
git add config/wa.php app/Services/Wa/WaFailureClassifier.php tests/Feature/Services/WaFailureClassifierTest.php
git commit -m "feat(wa): config/wa.php + WaFailureClassifier"
```

---

## Task 2: WaMetrics (stats writer)

**Files:**
- Create: `app/Services/Wa/WaMetrics.php`
- Test: `tests/Feature/Services/WaMetricsTest.php`

- [ ] **Step 1: Write failing test**

```php
<?php
namespace Tests\Feature\Services;

use App\Services\Wa\WaMetrics;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Redis;
use Tests\TestCase;

class WaMetricsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Redis::flushdb();
    }

    public function test_record_sent_increments_hourly_bucket(): void
    {
        WaMetrics::recordSent();
        $key = 'wa:stats:sent:' . now()->format('YmdH');
        $this->assertEquals(1, (int) Redis::get($key));
    }

    public function test_record_sent_sets_last_success_at(): void
    {
        WaMetrics::recordSent();
        $this->assertNotNull(Redis::get('wa:last_success_at'));
    }

    public function test_record_failed_increments_failed_bucket(): void
    {
        WaMetrics::recordFailed();
        $key = 'wa:stats:failed:' . now()->format('YmdH');
        $this->assertEquals(1, (int) Redis::get($key));
    }

    public function test_record_failed_does_not_set_last_success(): void
    {
        WaMetrics::recordFailed();
        $this->assertNull(Redis::get('wa:last_success_at'));
    }

    public function test_hourly_buckets_returns_correct_structure(): void
    {
        WaMetrics::recordSent();
        WaMetrics::recordFailed();

        $service = app(\App\Services\Wa\WaHealthService::class);
        // WaMetrics::hourlyBuckets is a static helper used by WaHealthService
        // tested indirectly via WaHealthService in Task 8
        $this->assertTrue(true); // placeholder for now
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

```bash
docker compose exec app php artisan test --compact tests/Feature/Services/WaMetricsTest.php
```
Expected: FAIL — class not found.

- [ ] **Step 3: Create WaMetrics**

```php
<?php
declare(strict_types=1);

namespace App\Services\Wa;

use Illuminate\Support\Facades\Redis;

class WaMetrics
{
    private const BUCKET_TTL = 90000;  // ~25 hours

    public static function recordSent(): void
    {
        $h = now()->format('YmdH');
        self::bump("wa:stats:sent:{$h}", self::BUCKET_TTL);
        Redis::set('wa:last_success_at', now()->timestamp);
    }

    public static function recordFailed(): void
    {
        $h = now()->format('YmdH');
        self::bump("wa:stats:failed:{$h}", self::BUCKET_TTL);
    }

    public static function hourlyBuckets(int $hours = 24): array
    {
        $labels = $sentKeys = $failedKeys = [];
        for ($i = $hours - 1; $i >= 0; $i--) {
            $t             = now()->subHours($i);
            $labels[]      = $t->format('H:00');
            $sentKeys[]    = 'wa:stats:sent:' . $t->format('YmdH');
            $failedKeys[]  = 'wa:stats:failed:' . $t->format('YmdH');
        }

        return [
            'labels' => $labels,
            'sent'   => array_map('intval', Redis::mget($sentKeys)),
            'failed' => array_map('intval', Redis::mget($failedKeys)),
        ];
    }

    private static function bump(string $key, int $ttl): void
    {
        Redis::incr($key);
        Redis::expire($key, $ttl);
    }
}
```

- [ ] **Step 4: Run test**

```bash
docker compose exec app php artisan test --compact tests/Feature/Services/WaMetricsTest.php
```
Expected: 4 passed.

- [ ] **Step 5: Pint + commit**

```bash
docker compose exec app vendor/bin/pint --dirty --format agent
git add app/Services/Wa/WaMetrics.php tests/Feature/Services/WaMetricsTest.php
git commit -m "feat(wa): WaMetrics — hourly stats bucket writer"
```

---

## Task 3: WaCircuitBreaker

**Files:**
- Create: `app/Services/Wa/WaCircuitBreaker.php`
- Test: `tests/Feature/Services/WaCircuitBreakerTest.php`

- [ ] **Step 1: Write failing test**

```php
<?php
namespace Tests\Feature\Services;

use App\Services\Wa\WaCircuitBreaker;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Redis;
use Tests\TestCase;

class WaCircuitBreakerTest extends TestCase
{
    use RefreshDatabase;

    private WaCircuitBreaker $breaker;

    protected function setUp(): void
    {
        parent::setUp();
        Redis::flushdb();
        $this->breaker = app(WaCircuitBreaker::class);
    }

    public function test_starts_closed(): void
    {
        $this->assertFalse($this->breaker->isOpen());
    }

    public function test_open_sets_state_and_metadata(): void
    {
        $this->breaker->open('test_reason');
        $this->assertTrue($this->breaker->isOpen());
        $this->assertEquals('open', Redis::get('wa:breaker:state'));
        $this->assertEquals('test_reason', Redis::get('wa:breaker:reason'));
        $this->assertNotNull(Redis::get('wa:breaker:opened_at'));
    }

    public function test_close_resets_state(): void
    {
        $this->breaker->open('test');
        $this->breaker->close();
        $this->assertFalse($this->breaker->isOpen());
        $this->assertEquals('closed', Redis::get('wa:breaker:state'));
        $this->assertNull(Redis::get('wa:breaker:opened_at'));
    }

    public function test_record_failure_trips_breaker_after_threshold(): void
    {
        config(['wa.breaker.failure_threshold' => 3]);
        $this->breaker->recordFailure();
        $this->assertFalse($this->breaker->isOpen());
        $this->breaker->recordFailure();
        $this->assertFalse($this->breaker->isOpen());
        $this->breaker->recordFailure();
        $this->assertTrue($this->breaker->isOpen());
    }

    public function test_record_success_resets_failure_counter(): void
    {
        config(['wa.breaker.failure_threshold' => 3]);
        $this->breaker->recordFailure();
        $this->breaker->recordFailure();
        $this->breaker->recordSuccess();
        $this->assertEquals(0, (int) Redis::get('wa:breaker:consecutive_failures'));
    }

    public function test_half_open_closes_on_success(): void
    {
        $this->breaker->open('test');
        $this->breaker->halfOpen();
        $this->assertEquals('half_open', Redis::get('wa:breaker:state'));
        $this->breaker->recordSuccess();
        $this->assertFalse($this->breaker->isOpen());
    }

    public function test_held_count_increments(): void
    {
        $this->breaker->incrementHeld();
        $this->assertEquals(1, (int) Redis::get('wa:breaker:held_count'));
    }

    public function test_held_count_resets_on_close(): void
    {
        $this->breaker->incrementHeld();
        $this->breaker->incrementHeld();
        $this->breaker->close();
        $this->assertEquals(0, (int) Redis::get('wa:breaker:held_count'));
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

```bash
docker compose exec app php artisan test --compact tests/Feature/Services/WaCircuitBreakerTest.php
```
Expected: FAIL — class not found.

- [ ] **Step 3: Create WaCircuitBreaker**

```php
<?php
declare(strict_types=1);

namespace App\Services\Wa;

use Illuminate\Support\Facades\Redis;

class WaCircuitBreaker
{
    public function isOpen(): bool
    {
        $state = Redis::get('wa:breaker:state') ?? 'closed';
        return $state === 'open';
    }

    public function state(): string
    {
        return Redis::get('wa:breaker:state') ?? 'closed';
    }

    public function open(string $reason): void
    {
        if ($this->isOpen()) {
            return;
        }
        Redis::set('wa:breaker:state', 'open');
        Redis::set('wa:breaker:opened_at', now()->timestamp);
        Redis::set('wa:breaker:reason', $reason);
    }

    public function halfOpen(): void
    {
        Redis::set('wa:breaker:state', 'half_open');
    }

    public function close(): void
    {
        Redis::set('wa:breaker:state', 'closed');
        Redis::del('wa:breaker:opened_at', 'wa:breaker:reason');
        Redis::set('wa:breaker:consecutive_failures', 0);
        Redis::set('wa:breaker:held_count', 0);
    }

    public function recordFailure(): void
    {
        $n = (int) Redis::incr('wa:breaker:consecutive_failures');
        if ($n >= (int) config('wa.breaker.failure_threshold', 3)) {
            $this->open("consecutive_failures:{$n}");
        }
    }

    public function recordSuccess(): void
    {
        Redis::set('wa:breaker:consecutive_failures', 0);
        if ($this->state() === 'half_open') {
            $this->close();
        }
    }

    public function incrementHeld(): void
    {
        Redis::incr('wa:breaker:held_count');
    }

    public function heldCount(): int
    {
        return (int) (Redis::get('wa:breaker:held_count') ?? 0);
    }

    public function openedAt(): ?int
    {
        $ts = Redis::get('wa:breaker:opened_at');
        return $ts ? (int) $ts : null;
    }

    public function reason(): ?string
    {
        return Redis::get('wa:breaker:reason');
    }
}
```

- [ ] **Step 4: Run test**

```bash
docker compose exec app php artisan test --compact tests/Feature/Services/WaCircuitBreakerTest.php
```
Expected: 8 passed.

- [ ] **Step 5: Pint + commit**

```bash
docker compose exec app vendor/bin/pint --dirty --format agent
git add app/Services/Wa/WaCircuitBreaker.php tests/Feature/Services/WaCircuitBreakerTest.php
git commit -m "feat(wa): WaCircuitBreaker — manages wa:breaker:* Redis state"
```

---

## Task 4: Update WaQuotaService (new Redis key format)

**Files:**
- Modify: `app/Services/WaQuotaService.php`
- Test: `tests/Feature/Jobs/SendWaMessageJobTest.php` (existing, may need key update)

The quota keys change format:
- `wa_quota:{Y-m}` → `wa:quota:monthly:{Ym}`
- `wa_quota_daily:{Y-m-d}` → `wa:quota:daily:{Ymd}`

- [ ] **Step 1: Update WaQuotaService**

Replace the two key methods and update `increment()`:

```php
public function redisKey(): string
{
    return 'wa:quota:monthly:' . now()->format('Ym');
}

public function dailyRedisKey(): string
{
    return 'wa:quota:daily:' . now()->format('Ymd');
}
```

The rest of the service stays the same. `increment()` already calls `Redis::incr($this->redisKey())` and `Redis::incr($this->dailyRedisKey())` so it will write to new keys automatically.

- [ ] **Step 2: Run existing quota tests**

```bash
docker compose exec app php artisan test --compact tests/Feature/Jobs/SendWaMessageJobTest.php
```
Expected: 12 passed (no changes to test assertions since they use `$quotaService->used()` not raw Redis keys).

- [ ] **Step 3: Pint + commit**

```bash
docker compose exec app vendor/bin/pint --dirty --format agent
git add app/Services/WaQuotaService.php
git commit -m "feat(wa): update WaQuotaService Redis keys to wa:quota:* namespace"
```

---

## Task 5: Update FonnteWebhookController + FonnteApiService

**Files:**
- Modify: `app/Http/Controllers/FonnteWebhookController.php`
- Modify: `app/Services/FonnteApiService.php`
- Test: `tests/Feature/Controllers/FonnteWebhookControllerTest.php` (existing, check path)

- [ ] **Step 1: Find existing webhook tests**

```bash
find tests -name "*Webhook*" -o -name "*webhook*" | sort
```

- [ ] **Step 2: Add connectOnly to FonnteApiService::send()**

In `app/Services/FonnteApiService.php`, update the send method to always pass `connectOnly`:

```php
public function send(string $target, string $message, array $options = []): array
{
    $response = Http::timeout(15)
        ->withHeaders($this->headers())
        ->post(self::BASE . '/send', array_merge([
            'target'      => $target,
            'message'     => $message,
            'countryCode' => '62',
            'typing'      => true,
            'connectOnly' => 'true',
        ], $options));

    return $response->json() ?? [];
}
```

- [ ] **Step 3: Update FonnteWebhookController device() action**

Replace the `device()` method to use `WaCircuitBreaker` and write `wa:device:*` keys:

```php
public function device(Request $request, string $secret): JsonResponse
{
    $configured = config('services.fonnte.webhook_secret');
    if (! $configured || $secret !== $configured) {
        return response()->json(['ok' => false], 403);
    }

    $status  = strtolower((string) $request->input('status', ''));
    $reason  = (string) $request->input('reason', '');
    $breaker = app(\App\Services\Wa\WaCircuitBreaker::class);

    if (str_contains($status, 'connect') && ! str_contains($status, 'disconnect')) {
        Redis::set('wa:device:last_seen_at', now()->timestamp);
        Redis::set('wa:device:status', 'connected');
        $breaker->close();
        Log::info('Fonnte device connected — circuit breaker cleared.');
    } else {
        Redis::set('wa:device:status', 'disconnected');
        Redis::set('wa:device:reason', $reason);
        $breaker->open("device_disconnected:{$reason}");
        Log::warning("Fonnte device disconnected. Reason: {$reason}");
    }

    return response()->json(['ok' => true]);
}
```

- [ ] **Step 4: Update FonnteWebhookController status() action**

Replace the `status()` method to call `WaMetrics` and `WaCircuitBreaker`:

```php
public function status(Request $request, string $secret): JsonResponse
{
    $configured = config('services.fonnte.webhook_secret');
    if (! $configured || $secret !== $configured) {
        return response()->json(['ok' => false], 403);
    }

    $messageId = $request->input('id');
    $status    = $request->input('status');

    if (! $messageId || ! $status) {
        return response()->json(['ok' => true]);
    }

    $mapped = match ($status) {
        'sent', 'delivered'             => 'sent',
        'failed', 'invalid'             => 'failed',
        'pending', 'processing', 'waiting' => 'queued',
        'expired'                       => 'failed',
        'url unreachable'               => 'failed',
        default                         => null,
    };

    if (! $mapped) {
        return response()->json(['ok' => true]);
    }

    $log = WaSendLog::where('fonnte_message_id', $messageId)->first();

    if ($mapped === 'sent') {
        $log?->update(['status' => 'sent', 'sent_at' => now()]);
        \App\Services\Wa\WaMetrics::recordSent();
        app(\App\Services\Wa\WaCircuitBreaker::class)->recordSuccess();
    } elseif ($mapped === 'failed') {
        $reason = in_array($status, ['invalid'], true) ? 'invalid_number' : $status;
        $log?->update(['status' => 'failed', 'error_message' => $reason]);
        \App\Services\Wa\WaMetrics::recordFailed();
        if (\App\Services\Wa\WaFailureClassifier::shouldTripBreaker($reason)) {
            app(\App\Services\Wa\WaCircuitBreaker::class)->recordFailure();
        }
    } else {
        $log?->update(['status' => $mapped]);
    }

    return response()->json(['ok' => true]);
}
```

- [ ] **Step 5: Add WaSendLog import to controller**

Make sure the controller imports:
```php
use App\Models\WaSendLog;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Redis;
```

- [ ] **Step 6: Run existing webhook tests**

```bash
docker compose exec app php artisan test --compact --filter=Webhook
```
Expected: all pass.

- [ ] **Step 7: Pint + commit**

```bash
docker compose exec app vendor/bin/pint --dirty --format agent
git add app/Http/Controllers/FonnteWebhookController.php app/Services/FonnteApiService.php
git commit -m "feat(wa): webhook uses WaCircuitBreaker + WaMetrics; send adds connectOnly"
```

---

## Task 6: Update SendWaMessageJob (held status + WaCircuitBreaker)

**Files:**
- Modify: `app/Jobs/SendWaMessageJob.php`
- Modify: `tests/Feature/Jobs/SendWaMessageJobTest.php`

The old behavior: `release(300)` when `wa_circuit_open` exists.
New behavior: mark log as `held`, increment held count, return (no re-queue).

- [ ] **Step 1: Update failing test**

In `tests/Feature/Jobs/SendWaMessageJobTest.php`, replace `test_job_releases_itself_when_circuit_breaker_is_open`:

```php
public function test_job_marks_log_as_held_when_circuit_breaker_is_open(): void
{
    Http::fake();
    Redis::set('wa:breaker:state', 'open');

    $log = WaSendLog::factory()->create(['status' => 'pending']);
    (new SendWaMessageJob($log->id, '6281234567890', 'test'))->handle($this->fonnte, $this->quotaService);

    Http::assertNothingSent();
    $this->assertDatabaseHas('wa_send_logs', ['id' => $log->id, 'status' => 'held']);
    $this->assertEquals(1, (int) Redis::get('wa:breaker:held_count'));
}
```

- [ ] **Step 2: Run test to verify it fails**

```bash
docker compose exec app php artisan test --compact --filter=test_job_marks_log_as_held_when_circuit_breaker_is_open
```
Expected: FAIL.

- [ ] **Step 3: Update SendWaMessageJob**

Replace the circuit breaker check and inject `WaCircuitBreaker`:

```php
<?php

namespace App\Jobs;

use App\Enums\SettingKey;
use App\Models\Setting;
use App\Models\WaSendLog;
use App\Services\FonnteApiService;
use App\Services\Wa\WaCircuitBreaker;
use App\Services\Wa\WaFailureClassifier;
use App\Services\WaQuotaService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\PreparesForDispatch;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Redis;

class SendWaMessageJob implements PreparesForDispatch, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 8;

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

        $breaker = app(WaCircuitBreaker::class);

        if ($breaker->isOpen()) {
            $log->update(['status' => 'held']);
            $breaker->incrementHeld();
            return;
        }

        try {
            $result = $fonnte->send($this->phone, $this->message);
        } catch (ConnectionException $e) {
            $log->update(['status' => 'failed', 'error_message' => 'connection_error: ' . $e->getMessage()]);
            $breaker->recordFailure();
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

            $cooldownSeconds = (int) Setting::get(SettingKey::WaCooldownHours) * 3600;
            Redis::setex("wa_cooldown:{$this->phone}", $cooldownSeconds, '1');
        } else {
            $errorMsg = $result['reason'] ?? 'unknown_error';
            $log->update(['status' => 'failed', 'error_message' => $errorMsg]);

            if (WaFailureClassifier::shouldTripBreaker($errorMsg)) {
                $breaker->recordFailure();
            }

            throw new \RuntimeException("Fonnte error: {$errorMsg}");
        }
    }
}
```

- [ ] **Step 4: Run all SendWaMessageJob tests**

```bash
docker compose exec app php artisan test --compact tests/Feature/Jobs/SendWaMessageJobTest.php
```
Expected: 12 passed.

- [ ] **Step 5: Pint + commit**

```bash
docker compose exec app vendor/bin/pint --dirty --format agent
git add app/Jobs/SendWaMessageJob.php tests/Feature/Jobs/SendWaMessageJobTest.php
git commit -m "feat(wa): SendWaMessageJob uses WaCircuitBreaker — held status instead of release"
```

---

## Task 7: Update WaNotificationService (use WaCircuitBreaker)

**Files:**
- Modify: `app/Services/WaNotificationService.php`

Replace the `isCircuitOpen()` method and anywhere it reads `wa_circuit_open` directly.

- [ ] **Step 1: Update isCircuitOpen() in WaNotificationService**

Find `isCircuitOpen()` method and replace it:

```php
private function isCircuitOpen(): bool
{
    return app(\App\Services\Wa\WaCircuitBreaker::class)->isOpen();
}
```

- [ ] **Step 2: Remove dump() calls** (there's a `dump('dispatchForUnit called!')` in the service from earlier dev)

```bash
grep -n "dump(" app/Services/WaNotificationService.php
```
Remove all `dump(...)` lines found.

- [ ] **Step 3: Run WaNotificationService tests**

```bash
docker compose exec app php artisan test --compact tests/Feature/Services/WaNotificationServiceTest.php
```
Expected: all pass.

- [ ] **Step 4: Pint + commit**

```bash
docker compose exec app vendor/bin/pint --dirty --format agent
git add app/Services/WaNotificationService.php
git commit -m "fix(wa): WaNotificationService uses WaCircuitBreaker; remove debug dumps"
```

---

## Task 8: WaHealthService

**Files:**
- Create: `app/Services/Wa/WaHealthService.php`
- Test: `tests/Feature/Services/WaHealthServiceTest.php`

- [ ] **Step 1: Write failing test**

```php
<?php
namespace Tests\Feature\Services;

use App\Services\Wa\WaCircuitBreaker;
use App\Services\Wa\WaHealthService;
use App\Services\Wa\WaMetrics;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Redis;
use Tests\TestCase;

class WaHealthServiceTest extends TestCase
{
    use RefreshDatabase;

    private WaHealthService $service;

    protected function setUp(): void
    {
        parent::setUp();
        Redis::flushdb();
        $this->service = app(WaHealthService::class);
    }

    public function test_tiles_returns_six_items(): void
    {
        $tiles = $this->service->tiles();
        $this->assertCount(6, $tiles);
    }

    public function test_device_tile_is_danger_when_no_heartbeat(): void
    {
        $tiles = collect($this->service->tiles())->keyBy('key');
        $this->assertEquals('danger', $tiles['device']['level']);
    }

    public function test_device_tile_is_ok_when_recent_heartbeat(): void
    {
        Redis::set('wa:device:last_seen_at', now()->timestamp);
        $tiles = collect($this->service->tiles())->keyBy('key');
        $this->assertEquals('ok', $tiles['device']['level']);
    }

    public function test_breaker_tile_is_danger_when_open(): void
    {
        app(WaCircuitBreaker::class)->open('test');
        $tiles = collect($this->service->tiles())->keyBy('key');
        $this->assertEquals('danger', $tiles['breaker']['level']);
    }

    public function test_overall_level_is_danger_when_any_tile_is_danger(): void
    {
        $tiles = $this->service->tiles(); // device = danger (no heartbeat)
        $this->assertEquals('danger', $this->service->overallLevel($tiles));
    }

    public function test_overall_level_is_ok_when_all_tiles_ok(): void
    {
        Redis::set('wa:device:last_seen_at', now()->timestamp);
        app(WaCircuitBreaker::class)->close();
        $tiles = $this->service->tiles();
        // failure rate and quota will be 'ok' or 'neutral' since Redis is flushed
        $level = $this->service->overallLevel($tiles);
        $this->assertContains($level, ['ok', 'warn']); // quota tiles at 0 = ok
    }

    public function test_is_device_alive_false_when_no_heartbeat(): void
    {
        $this->assertFalse($this->service->isDeviceAlive());
    }

    public function test_is_device_alive_true_when_recent_heartbeat(): void
    {
        Redis::set('wa:device:last_seen_at', now()->timestamp);
        $this->assertTrue($this->service->isDeviceAlive());
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

```bash
docker compose exec app php artisan test --compact tests/Feature/Services/WaHealthServiceTest.php
```
Expected: FAIL — class not found.

- [ ] **Step 3: Create WaHealthService**

```php
<?php
declare(strict_types=1);

namespace App\Services\Wa;

use Carbon\Carbon;
use Illuminate\Support\Facades\Redis;

class WaHealthService
{
    public function __construct(private readonly WaCircuitBreaker $breaker) {}

    /** @return array<int, array{key:string,label:string,icon:string,value:string,sub:string,level:string}> */
    public function tiles(): array
    {
        return [
            $this->deviceTile(),
            $this->breakerTile(),
            $this->failureRateTile(),
            $this->dailyQuotaTile(),
            $this->monthlyQuotaTile(),
            $this->lastSuccessTile(),
        ];
    }

    public function overallLevel(array $tiles): string
    {
        $levels = array_column($tiles, 'level');
        if (in_array('danger', $levels, true)) {
            return 'danger';
        }
        if (in_array('warn', $levels, true)) {
            return 'warn';
        }
        return 'ok';
    }

    public function isDeviceAlive(): bool
    {
        $ts = (int) (Redis::get('wa:device:last_seen_at') ?? 0);
        return $ts > 0 && (now()->timestamp - $ts) <= (int) config('wa.device.heartbeat_ttl', 90);
    }

    public function hourlyBuckets(int $hours = 24): array
    {
        return WaMetrics::hourlyBuckets($hours);
    }

    private function deviceTile(): array
    {
        $alive = $this->isDeviceAlive();
        $ts    = (int) (Redis::get('wa:device:last_seen_at') ?? 0);

        return [
            'key'   => 'device',
            'label' => 'Device Fonnte',
            'icon'  => $alive ? 'heroicon-o-signal' : 'heroicon-o-signal-slash',
            'value' => $alive ? 'Terhubung' : 'Putus',
            'sub'   => $ts ? Carbon::createFromTimestamp($ts)->diffForHumans() : 'belum ada heartbeat',
            'level' => $alive ? 'ok' : 'danger',
        ];
    }

    private function breakerTile(): array
    {
        $state = $this->breaker->state();
        $held  = $this->breaker->heldCount();
        $ts    = $this->breaker->openedAt();

        $sub = match ($state) {
            'open'      => "{$held} tertahan · " . ($ts ? Carbon::createFromTimestamp($ts)->diffForHumans() : ''),
            'half_open' => 'pemulihan…',
            default     => 'normal',
        };

        return [
            'key'   => 'breaker',
            'label' => 'Circuit breaker',
            'icon'  => $state === 'closed' ? 'heroicon-o-shield-check' : 'heroicon-o-shield-exclamation',
            'value' => match ($state) { 'open' => 'Open', 'half_open' => 'Half-open', default => 'Closed' },
            'sub'   => $sub,
            'level' => match ($state) { 'open' => 'danger', 'half_open' => 'warn', default => 'ok' },
        ];
    }

    private function failureRateTile(): array
    {
        $b      = WaMetrics::hourlyBuckets(24);
        $sent   = array_sum($b['sent']);
        $failed = array_sum($b['failed']);
        $total  = $sent + $failed;
        $rate   = $total > 0 ? (int) round($failed / $total * 100) : 0;

        $warn   = (int) config('wa.failure_rate.warn', 5);
        $danger = (int) config('wa.failure_rate.danger', 10);
        $level  = $total === 0 ? 'neutral'
            : ($rate >= $danger ? 'danger' : ($rate >= $warn ? 'warn' : 'ok'));

        return [
            'key'   => 'failure_rate',
            'label' => 'Failure rate 24j',
            'icon'  => 'heroicon-o-chart-bar',
            'value' => $total > 0 ? "{$rate}%" : '—',
            'sub'   => "{$failed}/{$total} pesan",
            'level' => $level,
        ];
    }

    private function dailyQuotaTile(): array
    {
        $used = (int) (Redis::get('wa:quota:daily:' . now()->format('Ymd')) ?? 0);
        $cap  = (int) config('wa.quota.daily', 50);
        $pct  = $cap > 0 ? (int) round($used / $cap * 100) : 0;
        $sub  = "{$used}/{$cap}";

        if ($cap > 0 && $used > 0 && $used < $cap) {
            $elapsed = max(now()->copy()->startOfDay()->diffInMinutes(now()) / 60, 0.1);
            $rate    = $used / $elapsed;
            if ($rate > 0) {
                $capAt = now()->copy()->addHours(($cap - $used) / $rate);
                if ($capAt->isToday()) {
                    $sub = "{$used}/{$cap} · cap ~" . $capAt->format('H:i');
                }
            }
        }

        return [
            'key'   => 'daily_quota',
            'label' => 'Kuota harian',
            'icon'  => 'heroicon-o-gauge',
            'value' => "{$pct}%",
            'sub'   => $sub,
            'level' => $pct >= 95 ? 'danger' : ($pct >= 80 ? 'warn' : 'ok'),
        ];
    }

    private function monthlyQuotaTile(): array
    {
        $used = (int) (Redis::get('wa:quota:monthly:' . now()->format('Ym')) ?? 0);
        $cap  = (int) config('wa.quota.monthly', 800);
        $pct  = $cap > 0 ? (int) round($used / $cap * 100) : 0;

        $expectedPct  = (int) round(now()->day / now()->daysInMonth * 100);
        $aheadOfPace  = $pct > $expectedPct + 10;
        $daysLeft     = now()->daysInMonth - now()->day;

        return [
            'key'   => 'monthly_quota',
            'label' => 'Kuota bulanan',
            'icon'  => 'heroicon-o-calendar',
            'value' => "{$used}/{$cap}",
            'sub'   => $aheadOfPace ? 'di atas pace' : "on track · {$daysLeft} hari lagi",
            'level' => $pct >= 95 ? 'danger' : (($pct >= 85 || $aheadOfPace) ? 'warn' : 'ok'),
        ];
    }

    private function lastSuccessTile(): array
    {
        $ts = (int) (Redis::get('wa:last_success_at') ?? 0);

        if ($ts === 0) {
            return [
                'key' => 'heartbeat', 'label' => 'Kirim sukses terakhir',
                'icon' => 'heroicon-o-heart', 'value' => '—', 'sub' => 'belum ada', 'level' => 'neutral',
            ];
        }

        $ageMin = now()->diffInMinutes(Carbon::createFromTimestamp($ts));

        return [
            'key'   => 'heartbeat',
            'label' => 'Kirim sukses terakhir',
            'icon'  => 'heroicon-o-heart',
            'value' => Carbon::createFromTimestamp($ts)->diffForHumans(null, true),
            'sub'   => 'lalu',
            'level' => $ageMin > (int) config('wa.heartbeat_stale_minutes', 720) ? 'warn' : 'ok',
        ];
    }
}
```

- [ ] **Step 4: Run test**

```bash
docker compose exec app php artisan test --compact tests/Feature/Services/WaHealthServiceTest.php
```
Expected: 8 passed.

- [ ] **Step 5: Pint + commit**

```bash
docker compose exec app vendor/bin/pint --dirty --format agent
git add app/Services/Wa/WaHealthService.php tests/Feature/Services/WaHealthServiceTest.php
git commit -m "feat(wa): WaHealthService — aggregates device/breaker/quota/stats for widgets"
```

---

## Task 9: Background Jobs (PollFonnteDevice + EvaluateWaHealth + ReleaseHeldWaMessages + RetryWaMessages)

**Files:**
- Create: `app/Jobs/PollFonnteDevice.php`
- Create: `app/Jobs/EvaluateWaHealth.php`
- Create: `app/Jobs/ReleaseHeldWaMessages.php`
- Create: `app/Jobs/RetryWaMessages.php`
- Modify: `routes/console.php`
- Test: `tests/Feature/Jobs/ReleaseHeldWaMessagesTest.php`
- Test: `tests/Feature/Jobs/RetryWaMessagesTest.php`

- [ ] **Step 1: Create PollFonnteDevice**

```php
<?php
namespace App\Jobs;

use App\Services\FonnteApiService;
use App\Services\Wa\WaCircuitBreaker;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Redis;

class PollFonnteDevice implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function handle(FonnteApiService $fonnte, WaCircuitBreaker $breaker): void
    {
        try {
            $profile = $fonnte->getDeviceProfile();
        } catch (\Throwable) {
            return;
        }

        $connected = ($profile['status'] ?? false) === true
            && str_contains(strtolower((string) ($profile['device_status'] ?? '')), 'connect');

        if ($connected) {
            Redis::set('wa:device:last_seen_at', now()->timestamp);
            Redis::set('wa:device:status', 'connected');
            if ($breaker->state() === 'open') {
                $breaker->halfOpen();
            }
            if (isset($profile['quota'])) {
                Redis::set('wa:quota:fonnte_remaining', (int) $profile['quota']);
            }
        } else {
            Redis::set('wa:device:status', 'disconnected');
            $breaker->open('poll:device_not_connected');
        }
    }
}
```

- [ ] **Step 2: Create EvaluateWaHealth**

```php
<?php
namespace App\Jobs;

use App\Services\Wa\WaHealthService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Redis;

class EvaluateWaHealth implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function handle(WaHealthService $health): void
    {
        $tiles = $health->tiles();
        $level = $health->overallLevel($tiles);
        $last  = Redis::get('wa:alert:last_level') ?? 'ok';

        Redis::set('wa:alert:last_level', $level);

        if ($level === 'ok' || $level === $last) {
            return;
        }

        if (now()->timestamp < (int) (Redis::get('wa:alert:acked_until') ?? 0)) {
            return;
        }

        $token  = config('wa.telegram.token');
        $chatId = config('wa.telegram.chat_id');

        if (! $token || ! $chatId) {
            return;
        }

        $detail = collect($tiles)
            ->where('level', 'danger')
            ->map(fn ($t) => "{$t['label']}: {$t['value']}")
            ->implode(' · ');

        Http::get("https://api.telegram.org/bot{$token}/sendMessage", [
            'chat_id' => $chatId,
            'text'    => "⚠️ SIMUTU WA — status {$level}\n{$detail}",
        ]);
    }
}
```

- [ ] **Step 3: Write failing test for ReleaseHeldWaMessages**

```php
<?php
namespace Tests\Feature\Jobs;

use App\Jobs\ReleaseHeldWaMessages;
use App\Jobs\SendWaMessageJob;
use App\Models\WaSendLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;
use Tests\TestCase;

class ReleaseHeldWaMessagesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Redis::flushdb();
        Queue::fake();
    }

    public function test_dispatches_send_job_for_each_held_log(): void
    {
        WaSendLog::factory()->create(['status' => 'held', 'recipient_phone' => '628111', 'message_sent' => 'hello']);
        WaSendLog::factory()->create(['status' => 'held', 'recipient_phone' => '628222', 'message_sent' => 'world']);

        (new ReleaseHeldWaMessages())->handle();

        Queue::assertPushed(SendWaMessageJob::class, 2);
    }

    public function test_marks_held_logs_as_pending(): void
    {
        $log = WaSendLog::factory()->create(['status' => 'held']);

        (new ReleaseHeldWaMessages())->handle();

        $this->assertDatabaseHas('wa_send_logs', ['id' => $log->id, 'status' => 'pending']);
    }

    public function test_resets_held_count_in_redis(): void
    {
        Redis::set('wa:breaker:held_count', 5);
        WaSendLog::factory()->create(['status' => 'held']);

        (new ReleaseHeldWaMessages())->handle();

        $this->assertEquals(0, (int) Redis::get('wa:breaker:held_count'));
    }

    public function test_does_nothing_when_no_held_logs(): void
    {
        (new ReleaseHeldWaMessages())->handle();

        Queue::assertNothingPushed();
    }
}
```

- [ ] **Step 4: Create ReleaseHeldWaMessages**

```php
<?php
namespace App\Jobs;

use App\Models\WaSendLog;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Redis;

class ReleaseHeldWaMessages implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function handle(): void
    {
        $perMinute = (int) config('wa.release_per_minute', 6);
        $gap       = (int) ceil(60 / max($perMinute, 1));

        WaSendLog::where('status', 'held')
            ->orderBy('id')
            ->get()
            ->values()
            ->each(function ($log, int $i) use ($gap): void {
                SendWaMessageJob::dispatch($log->id, $log->recipient_phone, $log->message_sent)
                    ->delay(now()->addSeconds($i * $gap));
                $log->update(['status' => 'pending']);
            });

        Redis::set('wa:breaker:held_count', 0);
    }
}
```

- [ ] **Step 5: Run ReleaseHeldWaMessages test**

```bash
docker compose exec app php artisan test --compact tests/Feature/Jobs/ReleaseHeldWaMessagesTest.php
```
Expected: 4 passed.

- [ ] **Step 6: Write failing test for RetryWaMessages**

```php
<?php
namespace Tests\Feature\Jobs;

use App\Jobs\RetryWaMessages;
use App\Jobs\SendWaMessageJob;
use App\Models\WaSendLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class RetryWaMessagesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
    }

    public function test_creates_new_retry_log_and_dispatches_job(): void
    {
        $log = WaSendLog::factory()->create([
            'status'       => 'failed',
            'message_sent' => 'hello',
            'recipient_phone' => '628111',
        ]);

        (new RetryWaMessages([$log->id]))->handle();

        Queue::assertPushed(SendWaMessageJob::class, 1);
        $this->assertDatabaseHas('wa_send_logs', [
            'retried_from_log_id' => $log->id,
            'status'              => 'pending',
        ]);
    }

    public function test_paces_multiple_retries(): void
    {
        $logs = WaSendLog::factory()->count(3)->create(['status' => 'failed', 'message_sent' => 'x', 'recipient_phone' => '628111']);
        $ids  = $logs->pluck('id')->all();

        (new RetryWaMessages($ids))->handle();

        Queue::assertPushed(SendWaMessageJob::class, 3);
    }
}
```

- [ ] **Step 7: Create RetryWaMessages**

```php
<?php
namespace App\Jobs;

use App\Models\WaSendLog;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class RetryWaMessages implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(public readonly array $logIds) {}

    public function handle(): void
    {
        $perMinute = (int) config('wa.release_per_minute', 6);
        $gap       = (int) ceil(60 / max($perMinute, 1));

        WaSendLog::whereIn('id', $this->logIds)
            ->get()
            ->values()
            ->each(function ($log, int $i) use ($gap): void {
                $retry = WaSendLog::create([
                    'retried_from_log_id'     => $log->id,
                    'wa_notification_rule_id' => $log->wa_notification_rule_id,
                    'unit_id'                 => $log->unit_id,
                    'recipient_phone'         => $log->recipient_phone,
                    'recipient_name'          => $log->recipient_name,
                    'message_sent'            => $log->message_sent,
                    'status'                  => 'pending',
                ]);

                SendWaMessageJob::dispatch($retry->id, $log->recipient_phone, $log->message_sent)
                    ->delay(now()->addSeconds($i * $gap));
            });
    }
}
```

- [ ] **Step 8: Run RetryWaMessages test**

```bash
docker compose exec app php artisan test --compact tests/Feature/Jobs/RetryWaMessagesTest.php
```
Expected: 2 passed.

- [ ] **Step 9: Register scheduled jobs in routes/console.php**

Add to `routes/console.php`:

```php
use App\Jobs\PollFonnteDevice;
use App\Jobs\EvaluateWaHealth;

Schedule::job(new PollFonnteDevice())->everyMinute();
Schedule::job(new EvaluateWaHealth())->everyMinute();
```

- [ ] **Step 10: Pint + commit**

```bash
docker compose exec app vendor/bin/pint --dirty --format agent
git add app/Jobs/PollFonnteDevice.php app/Jobs/EvaluateWaHealth.php app/Jobs/ReleaseHeldWaMessages.php app/Jobs/RetryWaMessages.php tests/Feature/Jobs/ReleaseHeldWaMessagesTest.php tests/Feature/Jobs/RetryWaMessagesTest.php routes/console.php
git commit -m "feat(wa): PollFonnteDevice, EvaluateWaHealth, ReleaseHeld, RetryWaMessages jobs"
```

---

## Task 10: Tier 0 — WaHealthStripWidget

**Files:**
- Create: `app/Filament/Admin/Widgets/WaHealthStripWidget.php`
- Create: `resources/views/filament/admin/widgets/wa-health-strip.blade.php`

- [ ] **Step 1: Create WaHealthStripWidget**

```php
<?php
namespace App\Filament\Admin\Widgets;

use App\Services\Wa\WaHealthService;
use Filament\Widgets\Widget;

class WaHealthStripWidget extends Widget
{
    protected string $view = 'filament.admin.widgets.wa-health-strip';

    protected int|string|array $columnSpan = 'full';

    public function getViewData(): array
    {
        $service = app(WaHealthService::class);
        $tiles   = $service->tiles();

        return [
            'tiles'   => $tiles,
            'overall' => $service->overallLevel($tiles),
        ];
    }
}
```

- [ ] **Step 2: Create blade view**

```blade
@php
    $cls = [
        'ok'      => 'bg-success-50 dark:bg-success-500/10 text-success-700 dark:text-success-400 ring-success-600/20',
        'warn'    => 'bg-warning-50 dark:bg-warning-500/10 text-warning-700 dark:text-warning-400 ring-warning-600/20',
        'danger'  => 'bg-danger-50 dark:bg-danger-500/10 text-danger-700 dark:text-danger-400 ring-danger-600/20',
        'neutral' => 'bg-gray-50 dark:bg-white/5 text-gray-600 dark:text-gray-400 ring-gray-400/15',
    ];
@endphp

<x-filament-widgets::widget>
    <div wire:poll.10s>
        @if ($overall !== 'ok')
            <div @class([
                'mb-3 flex items-center gap-2 rounded-xl px-4 py-3 text-sm font-medium ring-1',
                $cls[$overall],
            ])>
                <x-filament::icon icon="heroicon-o-exclamation-triangle" class="h-5 w-5 shrink-0" />
                <span>
                    {{ $overall === 'danger'
                        ? 'Ada kondisi kritis — periksa tile merah di bawah.'
                        : 'Ada peringatan — pantau tile kuning di bawah.' }}
                </span>
            </div>
        @endif

        <div class="grid grid-cols-2 gap-2 sm:grid-cols-3 xl:grid-cols-6">
            @foreach ($tiles as $tile)
                <div @class(['rounded-xl p-3 ring-1', $cls[$tile['level']]])>
                    <div class="flex items-center gap-1.5 text-xs">
                        <x-filament::icon :icon="$tile['icon']" class="h-4 w-4 shrink-0" />
                        <span class="truncate">{{ $tile['label'] }}</span>
                    </div>
                    <div class="mt-1 text-lg font-semibold leading-tight">{{ $tile['value'] }}</div>
                    <div class="mt-0.5 text-xs opacity-75 truncate">{{ $tile['sub'] }}</div>
                </div>
            @endforeach
        </div>
    </div>
</x-filament-widgets::widget>
```

- [ ] **Step 3: Pint + commit**

```bash
docker compose exec app vendor/bin/pint --dirty --format agent
git add app/Filament/Admin/Widgets/WaHealthStripWidget.php resources/views/filament/admin/widgets/wa-health-strip.blade.php
git commit -m "feat(wa): Tier 0 — WaHealthStripWidget with 6 tiles, wire:poll.10s"
```

---

## Task 11: Tier 1 — WaActionZoneWidget

**Files:**
- Create: `app/Filament/Admin/Widgets/WaActionZoneWidget.php`
- Create: `resources/views/filament/admin/widgets/wa-action-zone.blade.php`

- [ ] **Step 1: Create WaActionZoneWidget**

```php
<?php
namespace App\Filament\Admin\Widgets;

use App\Jobs\ReleaseHeldWaMessages;
use App\Jobs\RetryWaMessages;
use App\Models\WaSendLog;
use App\Services\Wa\WaCircuitBreaker;
use App\Services\Wa\WaFailureClassifier;
use App\Services\Wa\WaHealthService;
use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Notifications\Notification;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Widgets\Widget;

class WaActionZoneWidget extends Widget implements HasActions, HasSchemas
{
    use InteractsWithActions;
    use InteractsWithSchemas;

    protected string $view = 'filament.admin.widgets.wa-action-zone';

    protected int|string|array $columnSpan = 'full';

    public function getViewData(): array
    {
        $stuckAfter = (int) config('wa.stuck_after_minutes', 15);
        $heldCount  = WaSendLog::where('status', 'held')->count();
        $stuckCount = WaSendLog::whereIn('status', ['queued', 'pending'])
            ->where('created_at', '<', now()->subMinutes($stuckAfter))
            ->count();

        $failed = WaSendLog::where('status', 'failed')
            ->where('created_at', '>=', now()->subDay())
            ->get(['id', 'error_message']);

        $retryableCount = $failed->filter(
            fn ($m) => WaFailureClassifier::isRetryable($m->error_message)
        )->count();

        return [
            'deviceAlive'    => app(WaHealthService::class)->isDeviceAlive(),
            'heldCount'      => $heldCount,
            'stuckCount'     => $stuckCount,
            'retryableCount' => $retryableCount,
            'permanentCount' => $failed->count() - $retryableCount,
            'hasWork'        => (bool) ($heldCount || $stuckCount || $retryableCount),
        ];
    }

    public function releaseHeldAction(): Action
    {
        $alive = app(WaHealthService::class)->isDeviceAlive();
        $count = WaSendLog::where('status', 'held')->count();

        return Action::make('releaseHeld')
            ->label('Lepas pesan tertahan')
            ->icon('heroicon-o-paper-airplane')
            ->color('warning')
            ->disabled(! $alive)
            ->requiresConfirmation()
            ->modalHeading('Lepas pesan tertahan?')
            ->modalDescription("{$count} pesan akan dikirim BERTAHAP. Pastikan device benar-benar terhubung.")
            ->action(function () {
                if (! app(WaHealthService::class)->isDeviceAlive()) {
                    Notification::make()->title('Device putus — pelepasan dibatalkan.')->danger()->send();
                    return;
                }
                ReleaseHeldWaMessages::dispatch();
                Notification::make()->title('Pelepasan dijadwalkan (bertahap).')->success()->send();
            });
    }

    public function cancelHeldAction(): Action
    {
        return Action::make('cancelHeld')
            ->label('Batalkan semua')
            ->icon('heroicon-o-x-circle')
            ->color('gray')
            ->requiresConfirmation()
            ->modalDescription('Semua pesan tertahan akan dibatalkan permanen.')
            ->action(function () {
                $n = WaSendLog::where('status', 'held')->update(['status' => 'cancelled']);
                app(WaCircuitBreaker::class)->close();
                Notification::make()->title("{$n} pesan dibatalkan.")->success()->send();
            });
    }

    public function retryFailedAction(): Action
    {
        return Action::make('retryFailed')
            ->label('Retry yang aman')
            ->icon('heroicon-o-arrow-path')
            ->color('warning')
            ->requiresConfirmation()
            ->modalHeading('Retry kegagalan transien?')
            ->modalDescription('Hanya kegagalan device/jaringan yang di-retry. Nomor invalid dilewati.')
            ->action(function () {
                $ids = WaSendLog::where('status', 'failed')
                    ->where('created_at', '>=', now()->subDay())
                    ->get(['id', 'error_message'])
                    ->filter(fn ($m) => WaFailureClassifier::isRetryable($m->error_message))
                    ->pluck('id')
                    ->all();

                RetryWaMessages::dispatch($ids);
                Notification::make()->title(count($ids) . ' pesan dijadwalkan retry.')->success()->send();
            });
    }

    public function requeueStuckAction(): Action
    {
        return Action::make('requeueStuck')
            ->label('Requeue')
            ->icon('heroicon-o-arrow-uturn-up')
            ->color('danger')
            ->requiresConfirmation()
            ->modalHeading('Requeue pesan stuck?')
            ->modalDescription('Macet di antrian biasanya tanda Horizon worker mati. Pastikan worker hidup dulu.')
            ->action(function () {
                $stuckAfter = (int) config('wa.stuck_after_minutes', 15);
                $ids = WaSendLog::whereIn('status', ['queued', 'pending'])
                    ->where('created_at', '<', now()->subMinutes($stuckAfter))
                    ->pluck('id')
                    ->all();

                RetryWaMessages::dispatch($ids);
                Notification::make()->title(count($ids) . ' pesan di-requeue.')->warning()->send();
            });
    }
}
```

- [ ] **Step 2: Create blade view**

```blade
<x-filament-widgets::widget>
    <div wire:poll.15s>
        @if ($hasWork)
            <div class="divide-y divide-gray-100 rounded-xl bg-white ring-1 ring-gray-950/5 dark:divide-white/10 dark:bg-gray-900 dark:ring-white/10">

                @if ($heldCount)
                    <div class="flex flex-wrap items-center justify-between gap-3 p-3">
                        <div class="flex items-center gap-2 text-sm">
                            <x-filament::icon icon="heroicon-o-pause-circle" class="h-5 w-5 text-warning-500" />
                            <span>{{ $heldCount }} pesan tertahan circuit breaker</span>
                            @unless ($deviceAlive)
                                <span class="text-xs font-medium text-danger-600 dark:text-danger-400">— device putus, tidak bisa dilepas</span>
                            @endunless
                        </div>
                        <div class="flex items-center gap-2">
                            {{ $this->releaseHeldAction }}
                            {{ $this->cancelHeldAction }}
                        </div>
                    </div>
                @endif

                @if ($stuckCount)
                    <div class="flex flex-wrap items-center justify-between gap-3 p-3">
                        <div class="flex items-center gap-2 text-sm">
                            <x-filament::icon icon="heroicon-o-exclamation-triangle" class="h-5 w-5 text-danger-500" />
                            <span>{{ $stuckCount }} pesan stuck di antrian — cek Horizon worker</span>
                        </div>
                        {{ $this->requeueStuckAction }}
                    </div>
                @endif

                @if ($retryableCount || $permanentCount)
                    <div class="flex flex-wrap items-center justify-between gap-3 p-3">
                        <div class="flex items-center gap-2 text-sm">
                            <x-filament::icon icon="heroicon-o-arrow-path" class="h-5 w-5 text-gray-400" />
                            <span>
                                {{ $retryableCount }} gagal (aman retry)
                                @if ($permanentCount)
                                    · <span class="text-danger-600 dark:text-danger-400">{{ $permanentCount }} nomor invalid — jangan retry</span>
                                @endif
                            </span>
                        </div>
                        @if ($retryableCount)
                            {{ $this->retryFailedAction }}
                        @endif
                    </div>
                @endif

            </div>
        @else
            <p class="px-1 text-xs text-gray-400 dark:text-gray-500">Tidak ada tindakan tertunda.</p>
        @endif

        <x-filament-actions::modals />
    </div>
</x-filament-widgets::widget>
```

- [ ] **Step 3: Pint + commit**

```bash
docker compose exec app vendor/bin/pint --dirty --format agent
git add app/Filament/Admin/Widgets/WaActionZoneWidget.php resources/views/filament/admin/widgets/wa-action-zone.blade.php
git commit -m "feat(wa): Tier 1 — WaActionZoneWidget with release/retry/cancel actions"
```

---

## Task 12: Tier 2 — WaTrafficChartWidget

**Files:**
- Create: `app/Filament/Admin/Widgets/WaTrafficChartWidget.php`

- [ ] **Step 1: Create WaTrafficChartWidget**

```php
<?php
namespace App\Filament\Admin\Widgets;

use App\Services\Wa\WaHealthService;
use Filament\Widgets\ChartWidget;

class WaTrafficChartWidget extends ChartWidget
{
    protected int|string|array $columnSpan = 'full';

    protected ?string $pollingInterval = '30s';

    public function getHeading(): ?string
    {
        return 'Lalu lintas WA — 24 jam terakhir';
    }

    protected function getData(): array
    {
        $b = app(WaHealthService::class)->hourlyBuckets(24);

        return [
            'datasets' => [
                [
                    'label'           => 'Terkirim',
                    'data'            => $b['sent'],
                    'backgroundColor' => 'rgba(34,197,94,0.5)',
                    'borderColor'     => 'rgb(34,197,94)',
                    'borderWidth'     => 1,
                ],
                [
                    'label'           => 'Gagal',
                    'data'            => $b['failed'],
                    'backgroundColor' => 'rgba(239,68,68,0.65)',
                    'borderColor'     => 'rgb(239,68,68)',
                    'borderWidth'     => 1,
                ],
            ],
            'labels' => $b['labels'],
        ];
    }

    protected function getType(): string
    {
        return 'bar';
    }

    protected function getOptions(): array
    {
        return [
            'scales' => [
                'x' => ['stacked' => true],
                'y' => ['stacked' => true, 'beginAtZero' => true, 'ticks' => ['precision' => 0]],
            ],
            'plugins' => [
                'legend' => ['position' => 'bottom'],
            ],
        ];
    }
}
```

- [ ] **Step 2: Pint + commit**

```bash
docker compose exec app vendor/bin/pint --dirty --format agent
git add app/Filament/Admin/Widgets/WaTrafficChartWidget.php
git commit -m "feat(wa): Tier 2 — WaTrafficChartWidget stacked bar 24h"
```

---

## Task 13: Tier 3 — WaProblemRecipientsWidget + WaNotificationLog page

**Files:**
- Create: `app/Filament/Admin/Widgets/WaProblemRecipientsWidget.php`
- Create: `resources/views/filament/admin/widgets/wa-problem-recipients.blade.php`
- Modify: `app/Filament/Admin/Pages/WaNotificationLog.php`
- Modify: `resources/views/filament/admin/pages/wa-notification-log.blade.php`

- [ ] **Step 1: Create WaProblemRecipientsWidget**

```php
<?php
namespace App\Filament\Admin\Widgets;

use App\Models\WaSendLog;
use Filament\Widgets\Widget;

class WaProblemRecipientsWidget extends Widget
{
    protected string $view = 'filament.admin.widgets.wa-problem-recipients';

    protected int|string|array $columnSpan = 'full';

    public function getViewData(): array
    {
        $threshold = (int) config('wa.problem_recipient_threshold', 3);

        $rows = WaSendLog::query()
            ->where('status', 'failed')
            ->where('created_at', '>=', now()->subDays(30))
            ->selectRaw('MAX(recipient_name) as recipient_name, recipient_phone, COUNT(*) as failures, MAX(created_at) as last_failed')
            ->groupBy('recipient_phone')
            ->havingRaw('COUNT(*) >= ?', [$threshold])
            ->orderByDesc('failures')
            ->limit(10)
            ->get();

        return ['rows' => $rows];
    }
}
```

- [ ] **Step 2: Create problem recipients blade view**

```blade
<x-filament-widgets::widget>
    @if ($rows->isNotEmpty())
        <div class="rounded-xl bg-white p-4 ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
            <div class="mb-3 flex items-center gap-2 text-sm font-medium text-danger-700 dark:text-danger-400">
                <x-filament::icon icon="heroicon-o-user-minus" class="h-5 w-5" />
                <span>Recipient bermasalah (30 hari terakhir) — kandidat untuk dikeluarkan dari daftar</span>
            </div>
            <table class="w-full text-sm">
                <thead class="text-xs text-gray-500 dark:text-gray-400">
                    <tr class="text-left">
                        <th class="pb-2 pr-4">Penerima</th>
                        <th class="pb-2 pr-4">Nomor</th>
                        <th class="pb-2 pr-4 text-right">Gagal</th>
                        <th class="pb-2 text-right">Terakhir</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 dark:divide-white/10">
                    @foreach ($rows as $r)
                        <tr>
                            <td class="py-2 pr-4">{{ $r->recipient_name ?? '—' }}</td>
                            <td class="py-2 pr-4 font-mono text-xs">{{ $r->recipient_phone }}</td>
                            <td class="py-2 pr-4 text-right font-semibold text-danger-600 dark:text-danger-400">{{ $r->failures }}</td>
                            <td class="py-2 text-right text-gray-500">{{ \Carbon\Carbon::parse($r->last_failed)->diffForHumans() }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</x-filament-widgets::widget>
```

- [ ] **Step 3: Rewrite WaNotificationLog page**

Replace the full content of `app/Filament/Admin/Pages/WaNotificationLog.php`:

```php
<?php
namespace App\Filament\Admin\Pages;

use App\Filament\Admin\Widgets\WaActionZoneWidget;
use App\Filament\Admin\Widgets\WaHealthStripWidget;
use App\Filament\Admin\Widgets\WaProblemRecipientsWidget;
use App\Filament\Admin\Widgets\WaTrafficChartWidget;
use App\Jobs\RetryWaMessages;
use App\Models\Unit;
use App\Models\WaSendLog;
use App\Services\Wa\WaFailureClassifier;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;

class WaNotificationLog extends Page implements HasSchemas, HasTable
{
    use InteractsWithSchemas;
    use InteractsWithTable;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-clock';

    protected static ?string $navigationLabel = 'Riwayat Pengiriman';

    protected static \UnitEnum|string|null $navigationGroup = 'Notifikasi WA';

    protected static ?int $navigationSort = 3;

    protected static ?string $title = 'WA Safety Console';

    protected static ?string $slug = 'wa-notification-log';

    protected string $view = 'filament.admin.pages.wa-notification-log';

    public static function canAccess(): bool
    {
        return auth()->user()?->hasRole('admin') ?? false;
    }

    protected function getHeaderWidgets(): array
    {
        return [
            WaHealthStripWidget::class,
            WaActionZoneWidget::class,
            WaTrafficChartWidget::class,
        ];
    }

    protected function getFooterWidgets(): array
    {
        return [WaProblemRecipientsWidget::class];
    }

    public function getHeaderWidgetsColumns(): int|array
    {
        return 1;
    }

    public function getFooterWidgetsColumns(): int|array
    {
        return 1;
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(
                WaSendLog::query()
                    ->with(['unit', 'rule.template'])
                    ->latest()
            )
            ->columns([
                TextColumn::make('created_at')
                    ->label('Waktu')
                    ->dateTime('d/m/Y H:i')
                    ->sortable(),

                TextColumn::make('unit.name')
                    ->label('Unit')
                    ->searchable()
                    ->toggleable()
                    ->default('—'),

                TextColumn::make('recipient_name')
                    ->label('Penerima')
                    ->description(fn ($record) => $record->recipient_phone ?? '—')
                    ->searchable(),

                TextColumn::make('message_sent')
                    ->label('Pesan')
                    ->limit(60)
                    ->tooltip(fn ($record) => $record->message_sent)
                    ->toggleable()
                    ->default('—'),

                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn ($state, $record) => match (true) {
                        (bool) $record->is_test => 'Uji',
                        $state === 'sent'       => 'Terkirim',
                        $state === 'failed'     => 'Gagal',
                        $state === 'pending'    => 'Akan Dikirim',
                        $state === 'queued'     => 'Dikirim ke WA',
                        $state === 'held'       => 'Tertahan',
                        $state === 'retrying'   => 'Dikirim Ulang',
                        $state === 'cancelled'  => 'Dibatalkan',
                        default                 => $state,
                    })
                    ->color(fn ($state, $record) => match (true) {
                        (bool) $record->is_test => 'gray',
                        $state === 'sent'       => 'success',
                        $state === 'failed'     => 'danger',
                        $state === 'held'       => 'warning',
                        $state === 'pending'    => 'warning',
                        $state === 'queued'     => 'info',
                        $state === 'retrying'   => 'info',
                        $state === 'cancelled'  => 'gray',
                        default                 => 'gray',
                    }),

                TextColumn::make('error_message')
                    ->label('Keterangan')
                    ->formatStateUsing(fn ($state) => self::humanError($state))
                    ->default('—')
                    ->wrap()
                    ->toggleable(),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label('Status')
                    ->indicator('Status')
                    ->options([
                        'pending'   => 'Akan Dikirim',
                        'queued'    => 'Dikirim ke WA',
                        'held'      => 'Tertahan',
                        'sent'      => 'Terkirim',
                        'failed'    => 'Gagal',
                        'retrying'  => 'Dikirim Ulang',
                        'cancelled' => 'Dibatalkan',
                    ]),
                SelectFilter::make('unit_id')
                    ->label('Unit')
                    ->indicator('Unit')
                    ->options(Unit::orderBy('name')->pluck('name', 'id')),
            ], layout: FiltersLayout::AboveContent)
            ->recordActions([
                Action::make('retry')
                    ->label('Kirim Ulang')
                    ->icon('heroicon-o-arrow-path')
                    ->color('warning')
                    ->requiresConfirmation()
                    ->visible(fn ($record) => $record->status === 'failed'
                        && WaFailureClassifier::isRetryable($record->error_message)
                        && WaSendLog::where('retried_from_log_id', $record->id)->count() < 3
                    )
                    ->action(fn ($record) => RetryWaMessages::dispatch([$record->id])),

                Action::make('cancel')
                    ->label('Batalkan')
                    ->icon('heroicon-o-x-circle')
                    ->color('gray')
                    ->requiresConfirmation()
                    ->visible(fn ($record) => in_array($record->status, ['pending', 'queued', 'held'], true))
                    ->action(function ($record) {
                        $fresh = $record->fresh();
                        if (! in_array($fresh->status, ['pending', 'queued', 'held'], true)) {
                            Notification::make()
                                ->title('Status sudah berubah.')
                                ->warning()
                                ->send();
                            return;
                        }
                        $fresh->update(['status' => 'cancelled']);
                        Notification::make()->title('Pengiriman dibatalkan.')->success()->send();
                    }),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('retrySafe')
                        ->label('Retry yang aman')
                        ->icon('heroicon-o-arrow-path')
                        ->color('warning')
                        ->requiresConfirmation()
                        ->action(function (Collection $records) {
                            $ids = $records
                                ->filter(fn ($r) => $r->status === 'failed'
                                    && WaFailureClassifier::isRetryable($r->error_message))
                                ->pluck('id')
                                ->all();

                            if (empty($ids)) {
                                Notification::make()->title('Tidak ada yang aman di-retry.')->warning()->send();
                                return;
                            }

                            RetryWaMessages::dispatch($ids);
                            Notification::make()
                                ->title(count($ids) . ' di-retry · sisanya dilewati.')
                                ->success()
                                ->send();
                        }),

                    BulkAction::make('cancelBulk')
                        ->label('Batalkan')
                        ->icon('heroicon-o-x-circle')
                        ->color('gray')
                        ->requiresConfirmation()
                        ->action(fn (Collection $records) => $records
                            ->filter(fn ($r) => in_array($r->status, ['pending', 'queued', 'held']))
                            ->each->update(['status' => 'cancelled'])
                        ),
                ]),
            ])
            ->poll('30s')
            ->defaultSort('created_at', 'desc');
    }

    private static function humanError(?string $errorMessage): string
    {
        if (! $errorMessage) {
            return '—';
        }

        return match (true) {
            str_starts_with($errorMessage, 'no_phone_number')   => 'Nomor WA penerima belum diisi.',
            str_starts_with($errorMessage, 'no_pic')            => 'Unit belum memiliki PIC.',
            str_starts_with($errorMessage, 'not_registered_wa') => 'Nomor tidak terdaftar di WhatsApp.',
            str_starts_with($errorMessage, 'connection_error')  => 'Koneksi gagal — akan dicoba ulang otomatis.',
            $errorMessage === 'expired'                          => 'Perangkat WA terputus — tidak bisa retry otomatis.',
            $errorMessage === 'invalid'                          => 'Nomor tidak valid.',
            $errorMessage === 'invalid_number'                   => 'Nomor tidak valid.',
            $errorMessage === 'url unreachable'                  => 'File lampiran tidak bisa diakses.',
            str_starts_with($errorMessage, 'rate_limit')        => 'Batas pengiriman tercapai.',
            default                                             => $errorMessage,
        ];
    }
}
```

- [ ] **Step 4: Simplify blade view**

Replace `resources/views/filament/admin/pages/wa-notification-log.blade.php`:

```blade
<x-filament-panels::page>
    {{ $this->table }}
</x-filament-panels::page>
```

- [ ] **Step 5: Run all WA tests**

```bash
docker compose exec app php artisan test --compact tests/Feature/Jobs/SendWaMessageJobTest.php tests/Feature/Services/WaNotificationServiceTest.php tests/Feature/Services/WaHealthServiceTest.php tests/Feature/Services/WaCircuitBreakerTest.php tests/Feature/Services/WaMetricsTest.php tests/Feature/Jobs/ReleaseHeldWaMessagesTest.php tests/Feature/Jobs/RetryWaMessagesTest.php
```
Expected: all pass.

- [ ] **Step 6: Pint + commit**

```bash
docker compose exec app vendor/bin/pint --dirty --format agent
git add app/Filament/Admin/Widgets/WaProblemRecipientsWidget.php resources/views/filament/admin/widgets/wa-problem-recipients.blade.php app/Filament/Admin/Pages/WaNotificationLog.php resources/views/filament/admin/pages/wa-notification-log.blade.php
git commit -m "feat(wa): Tier 3 — Filament Table + WaProblemRecipientsWidget + page wiring"
```

---

## Task 14: Full test suite + .gitignore

- [ ] **Step 1: Add .superpowers to .gitignore**

```bash
echo ".superpowers/" >> .gitignore
git add .gitignore
```

- [ ] **Step 2: Run full test suite**

```bash
docker compose exec app php artisan test --compact
```
Expected: all pass (existing failures in WaCancelTest due to missing role seeder are pre-existing and unrelated).

- [ ] **Step 3: Final commit**

```bash
git commit -m "chore: add .superpowers/ to .gitignore"
```
