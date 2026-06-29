# Fonnte Token Runtime Config Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Admin bisa mengganti token Fonnte sepenuhnya dari UI, sekali simpan webhook
terdaftar ke akun baru dan data lama dibersihkan, tanpa restart container atau coding.

**Architecture:** Token & webhook secret pindah dari `.env` ke tabel `settings`, dibaca lewat
SATU accessor terpusat (`FonnteApiService::token()` / `::webhookSecret()`) yang membaca
`Setting::get()` (cache Redis, di-flush otomatis saat save) dengan fallback ke `config()`.
Flow ganti token (`WaConnectionService::switchToken()`) bekerja dengan variabel lokal,
menulis ke settings hanya setelah Fonnte mengonfirmasi validasi token + registrasi webhook.
Rotasi secret membuat webhook akun lama otomatis 403; guard nomor device di webhook handler
menolak event dari nomor asing.

**Tech Stack:** Laravel 13, Filament v5, PostgreSQL (settings), Redis (cache+queue, shared
antar proses), PHPUnit.

## Global Constraints

- `CACHE_STORE=redis`, `QUEUE_CONNECTION=redis` — cache shared antar web + Horizon. JANGAN
  hydrate `config(['services.fonnte.*' => ...])` saat boot (Horizon long-running akan beku).
  Selalu baca fresh lewat accessor.
- Semua pembacaan token/secret HARUS lewat accessor terpusat. Tidak ada `config('services.fonnte.token')`
  / `config('services.fonnte.webhook_secret')` langsung di kode aplikasi setelah Task 2
  (kecuali di dalam accessor itu sendiri sebagai fallback).
- Teks UI tanpa em dash (`—`). Pakai koma/titik/tulis ulang.
- PHP: curly braces wajib, explicit return types, constructor property promotion.
- Test: PHPUnit, `php artisan test --compact --filter=...`. Jalankan `vendor/bin/pint --dirty --format agent` sebelum commit.

---

### Task 1: Tambah SettingKey + seed baris settings

**Files:**
- Modify: `app/Enums/SettingKey.php`
- Modify: `database/seeders/SettingsSeeder.php`
- Test: `tests/Feature/SettingKeyFonnteTest.php` (create)

**Interfaces:**
- Produces: `SettingKey::FonnteToken` (value `fonnte_token`, default `''`),
  `SettingKey::FonnteWebhookSecret` (value `fonnte_webhook_secret`, default `''`).

- [ ] **Step 1: Write the failing test**

Create `tests/Feature/SettingKeyFonnteTest.php`:

```php
<?php

namespace Tests\Feature;

use App\Enums\SettingKey;
use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SettingKeyFonnteTest extends TestCase
{
    use RefreshDatabase;

    public function test_fonnte_token_key_defaults_to_empty_string(): void
    {
        $this->assertSame('fonnte_token', SettingKey::FonnteToken->value);
        $this->assertSame('', SettingKey::FonnteToken->default());
        $this->assertSame('', Setting::get(SettingKey::FonnteToken));
    }

    public function test_fonnte_webhook_secret_key_defaults_to_empty_string(): void
    {
        $this->assertSame('fonnte_webhook_secret', SettingKey::FonnteWebhookSecret->value);
        $this->assertSame('', SettingKey::FonnteWebhookSecret->default());
        $this->assertSame('', Setting::get(SettingKey::FonnteWebhookSecret));
    }

    public function test_seeder_creates_fonnte_rows(): void
    {
        $this->seed(\Database\Seeders\SettingsSeeder::class);

        $this->assertDatabaseHas('settings', ['key' => 'fonnte_token']);
        $this->assertDatabaseHas('settings', ['key' => 'fonnte_webhook_secret']);
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test --compact --filter=SettingKeyFonnteTest`
Expected: FAIL — `Error: undefined case FonnteToken` (atau enum tryFrom null).

- [ ] **Step 3: Add enum cases**

In `app/Enums/SettingKey.php`, after line `case WaCancelWindowSeconds = 'wa_cancel_window_seconds';`:

```php
    case FonnteToken = 'fonnte_token';
    case FonnteWebhookSecret = 'fonnte_webhook_secret';
```

In the `default()` match, before the closing `};`, add:

```php
            self::FonnteToken => '',
            self::FonnteWebhookSecret => '',
```

- [ ] **Step 4: Add seeder rows**

In `database/seeders/SettingsSeeder.php`, before the closing `}` of `run()`:

```php
        Setting::firstOrCreate(
            ['key' => 'fonnte_token'],
            ['value' => '', 'description' => 'Token API Fonnte untuk pengiriman WhatsApp (diatur dari Pengaturan Sistem)']
        );

        Setting::firstOrCreate(
            ['key' => 'fonnte_webhook_secret'],
            ['value' => '', 'description' => 'Secret URL webhook Fonnte, dibuat otomatis saat token diganti']
        );
```

- [ ] **Step 5: Run test to verify it passes**

Run: `php artisan test --compact --filter=SettingKeyFonnteTest`
Expected: PASS (3 tests).

- [ ] **Step 6: Commit**

```bash
vendor/bin/pint --dirty --format agent
git add app/Enums/SettingKey.php database/seeders/SettingsSeeder.php tests/Feature/SettingKeyFonnteTest.php
git commit -m "feat(wa): settings key untuk fonnte token & webhook secret"
```

---

### Task 2: Accessor terpusat + token override + migrasi semua call-site

**Files:**
- Modify: `app/Services/FonnteApiService.php`
- Modify: `app/Services/WaNotificationService.php:41`, `:148`
- Modify: `app/Services/Wa/WaConnectionService.php:20`, `:68`
- Modify: `app/Http/Controllers/FonnteWebhookController.php:19`, `:80`
- Modify: `tests/Feature/FonnteApiServiceTest.php` (add RefreshDatabase + accessor test)

**Interfaces:**
- Produces: `FonnteApiService::token(): string`, `FonnteApiService::webhookSecret(): string`
  (static). `getDeviceProfile(?string $token = null): array`,
  `updateDevice(array $params, ?string $token = null): bool` — `$token` override dipakai
  saat memvalidasi token baru sebelum disimpan.
- Consumes: `SettingKey::FonnteToken`, `SettingKey::FonnteWebhookSecret` (Task 1).

- [ ] **Step 1: Write the failing test**

In `tests/Feature/FonnteApiServiceTest.php`, add `use Illuminate\Foundation\Testing\RefreshDatabase;`
and `use App\Models\Setting; use App\Enums\SettingKey;` at top, add `use RefreshDatabase;`
inside the class (first line of class body), then add:

```php
    public function test_token_reads_from_settings_when_present(): void
    {
        Setting::updateOrCreate(['key' => SettingKey::FonnteToken->value], ['value' => 'db-token']);

        $this->assertSame('db-token', FonnteApiService::token());
    }

    public function test_token_falls_back_to_config_when_settings_empty(): void
    {
        config(['services.fonnte.token' => 'env-token']);

        $this->assertSame('env-token', FonnteApiService::token());
    }

    public function test_get_device_profile_uses_token_override(): void
    {
        Http::fake(['api.fonnte.com/device' => Http::response(['status' => true, 'device' => '628000', 'name' => 'X'])]);

        $this->service->getDeviceProfile('override-token');

        Http::assertSent(fn ($req) => $req->header('Authorization')[0] === 'override-token');
    }
```

Note: `FonnteApiService` import already present. Add `use App\Models\Setting;` and
`use App\Enums\SettingKey;` to the use-block.

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test --compact --filter=FonnteApiServiceTest`
Expected: FAIL — `Call to undefined method ...::token()`.

- [ ] **Step 3: Rewrite FonnteApiService header + accessor + overrides**

Replace `app/Services/FonnteApiService.php` lines 1-16 (top of class through `headers()`):

```php
<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\SettingKey;
use App\Models\Setting;
use Illuminate\Support\Facades\Http;

class FonnteApiService
{
    private const BASE = 'https://api.fonnte.com';

    public static function token(): string
    {
        return Setting::get(SettingKey::FonnteToken) ?: (string) config('services.fonnte.token', '');
    }

    public static function webhookSecret(): string
    {
        return Setting::get(SettingKey::FonnteWebhookSecret) ?: (string) config('services.fonnte.webhook_secret', '');
    }

    private function headers(?string $token = null): array
    {
        return ['Authorization' => $token ?: self::token()];
    }
```

Then update `getDeviceProfile` and `updateDevice` signatures + header calls:

```php
    public function getDeviceProfile(?string $token = null): array
    {
        $response = Http::timeout(15)
            ->withHeaders($this->headers($token))
            ->post(self::BASE.'/device');

        return $response->json() ?? [];
    }

    public function updateDevice(array $params, ?string $token = null): bool
    {
        $response = Http::timeout(15)
            ->withHeaders($this->headers($token))
            ->post(self::BASE.'/update-device', $params);

        return $response->json('status') === true;
    }
```

- [ ] **Step 4: Migrate token call-sites**

`app/Services/WaNotificationService.php:41` and `:148` — replace both:
```php
        if (empty(config('services.fonnte.token'))) {
```
with:
```php
        if (empty(\App\Services\FonnteApiService::token())) {
```

`app/Services/Wa/WaConnectionService.php:20` — replace:
```php
        if (blank(config('services.fonnte.token'))) {
```
with:
```php
        if (blank(FonnteApiService::token())) {
```
(`FonnteApiService` already imported in this file.)

`app/Services/Wa/WaConnectionService.php:68` — replace:
```php
        $secret = config('services.fonnte.webhook_secret');
```
with:
```php
        $secret = FonnteApiService::webhookSecret();
```

`app/Http/Controllers/FonnteWebhookController.php:19` and `:80` — replace both:
```php
        $configured = config('services.fonnte.webhook_secret');
```
with:
```php
        $configured = \App\Services\FonnteApiService::webhookSecret();
```

- [ ] **Step 5: Run tests to verify they pass**

Run: `php artisan test --compact --filter=FonnteApiServiceTest`
Expected: PASS. The existing `test_get_device_profile_returns_quota_and_status` still passes
because DB setting is empty → `token()` falls back to `config('services.fonnte.token')`.

Run: `php artisan test --compact --filter=FonnteWebhookTest`
Expected: PASS (webhook tests set `config('services.fonnte.webhook_secret')`; DB empty →
`webhookSecret()` falls back to config).

- [ ] **Step 6: Commit**

```bash
vendor/bin/pint --dirty --format agent
git add app/Services/FonnteApiService.php app/Services/WaNotificationService.php app/Services/Wa/WaConnectionService.php app/Http/Controllers/FonnteWebhookController.php tests/Feature/FonnteApiServiceTest.php
git commit -m "feat(wa): accessor terpusat token & webhook secret dari settings"
```

---

### Task 3: WaConnectionService::switchToken()

**Files:**
- Modify: `app/Services/Wa/WaConnectionService.php`
- Test: `tests/Feature/WaConnectionSwitchTokenTest.php` (create)

**Interfaces:**
- Consumes: `FonnteApiService::getDeviceProfile(?string $token)`,
  `FonnteApiService::updateDevice(array, ?string $token)` (Task 2);
  `WaCircuitBreaker::close()`; existing `forgetRuntimeStatus()`, `rememberDeviceProfile()`.
- Produces: `switchToken(string $token): array` returning
  `{ok: bool, connected?: bool, title: string, message: string, device?: string, name?: string}`.
  Settings ditulis HANYA jika token valid DAN webhook terdaftar.

- [ ] **Step 1: Write the failing test**

Create `tests/Feature/WaConnectionSwitchTokenTest.php`:

```php
<?php

namespace Tests\Feature;

use App\Enums\SettingKey;
use App\Models\Setting;
use App\Services\Wa\WaConnectionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Redis;
use Tests\TestCase;

class WaConnectionSwitchTokenTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Redis::flushdb();
    }

    private function service(): WaConnectionService
    {
        return app(WaConnectionService::class);
    }

    public function test_success_saves_token_secret_redis_and_registers_webhook(): void
    {
        Http::fake([
            'api.fonnte.com/device' => Http::response(['status' => true, 'device' => '628111', 'name' => 'RS', 'device_status' => 'connect', 'quota' => '900']),
            'api.fonnte.com/update-device' => Http::response(['status' => true]),
        ]);

        $result = $this->service()->switchToken('new-token');

        $this->assertTrue($result['ok']);
        $this->assertTrue($result['connected']);
        $this->assertSame('628111', $result['device']);
        $this->assertSame('new-token', Setting::get(SettingKey::FonnteToken));
        $this->assertNotSame('', Setting::get(SettingKey::FonnteWebhookSecret));
        $this->assertSame('628111', Redis::get('wa:device:number'));
        Http::assertSent(fn ($req) => str_contains($req->url(), 'update-device') && $req->header('Authorization')[0] === 'new-token');
    }

    public function test_empty_token_rejected_without_changes(): void
    {
        $result = $this->service()->switchToken('   ');

        $this->assertFalse($result['ok']);
        $this->assertSame('', Setting::get(SettingKey::FonnteToken));
        Http::assertNothingSent();
    }

    public function test_invalid_token_saves_nothing(): void
    {
        Http::fake(['api.fonnte.com/device' => Http::response(['status' => false])]);

        $result = $this->service()->switchToken('bad-token');

        $this->assertFalse($result['ok']);
        $this->assertSame('', Setting::get(SettingKey::FonnteToken));
        $this->assertNull(Redis::get('wa:device:number'));
    }

    public function test_unreachable_fonnte_saves_nothing(): void
    {
        Http::fake(['api.fonnte.com/device' => fn () => throw new \RuntimeException('timeout')]);

        $result = $this->service()->switchToken('any-token');

        $this->assertFalse($result['ok']);
        $this->assertSame('', Setting::get(SettingKey::FonnteToken));
    }

    public function test_webhook_registration_failure_saves_nothing(): void
    {
        Http::fake([
            'api.fonnte.com/device' => Http::response(['status' => true, 'device' => '628111', 'name' => 'RS', 'device_status' => 'connect']),
            'api.fonnte.com/update-device' => Http::response(['status' => false]),
        ]);

        $result = $this->service()->switchToken('new-token');

        $this->assertFalse($result['ok']);
        $this->assertSame('', Setting::get(SettingKey::FonnteToken));
        $this->assertNull(Redis::get('wa:device:number'));
    }

    public function test_token_valid_but_device_disconnected_saves_and_flags(): void
    {
        Http::fake([
            'api.fonnte.com/device' => Http::response(['status' => true, 'device' => '628111', 'name' => 'RS', 'device_status' => 'disconnect']),
            'api.fonnte.com/update-device' => Http::response(['status' => true]),
        ]);

        $result = $this->service()->switchToken('new-token');

        $this->assertTrue($result['ok']);
        $this->assertFalse($result['connected']);
        $this->assertSame('new-token', Setting::get(SettingKey::FonnteToken));
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test --compact --filter=WaConnectionSwitchTokenTest`
Expected: FAIL — `Call to undefined method ...::switchToken()`.

- [ ] **Step 3: Add imports + helper + switchToken**

In `app/Services/Wa/WaConnectionService.php`, ensure the use-block has:
```php
use App\Enums\SettingKey;
use App\Models\Setting;
use Illuminate\Support\Facades\Auth;
```
(`FonnteApiService`, `Cache`, `Redis` already imported. `WaCircuitBreaker` is in same
namespace `App\Services\Wa` so no import needed.)

Add these two methods inside the class (after `rememberDeviceProfile`):

```php
    /**
     * @return array{ok: bool, connected?: bool, title: string, message: string, device?: string, name?: string}
     */
    public function switchToken(string $token): array
    {
        $token = trim($token);

        if ($token === '') {
            return [
                'ok' => false,
                'title' => 'Token belum diisi',
                'message' => 'Masukkan token Fonnte terlebih dahulu.',
            ];
        }

        $api = app(FonnteApiService::class);

        try {
            $profile = $api->getDeviceProfile($token);
        } catch (\Throwable) {
            return [
                'ok' => false,
                'title' => 'Belum bisa menghubungi Fonnte',
                'message' => 'Cek koneksi internet server, lalu coba lagi. Tidak ada perubahan yang disimpan.',
            ];
        }

        if (($profile['status'] ?? false) !== true) {
            return [
                'ok' => false,
                'title' => 'Token tidak dikenali',
                'message' => 'Periksa kembali token Fonnte. Tidak ada perubahan yang disimpan.',
            ];
        }

        $deviceNumber = (string) ($profile['device'] ?? '');
        $deviceName = (string) ($profile['name'] ?? '');
        $deviceConnected = ($profile['device_status'] ?? '') === 'connect';
        $secret = bin2hex(random_bytes(16));

        if (! $this->registerWebhooksWith($token, $secret, $deviceNumber, $deviceName)) {
            return [
                'ok' => false,
                'title' => 'Webhook gagal didaftarkan',
                'message' => 'Coba ulangi sebentar lagi. Tidak ada perubahan yang disimpan.',
            ];
        }

        $userId = Auth::id();
        Setting::updateOrCreate(['key' => SettingKey::FonnteToken->value], ['value' => $token, 'updated_by' => $userId]);
        Setting::updateOrCreate(['key' => SettingKey::FonnteWebhookSecret->value], ['value' => $secret, 'updated_by' => $userId]);

        $this->forgetRuntimeStatus();
        $this->rememberDeviceProfile($profile, connected: $deviceConnected);
        app(WaCircuitBreaker::class)->close();

        if (! $deviceConnected) {
            return [
                'ok' => true,
                'connected' => false,
                'title' => 'Token tersimpan, nomor belum terhubung',
                'message' => "Token valid dan webhook terdaftar, tapi nomor {$deviceNumber} belum terhubung di Fonnte. Scan QR di dashboard Fonnte, lalu cek koneksi lagi.",
                'device' => $deviceNumber,
                'name' => $deviceName,
            ];
        }

        return [
            'ok' => true,
            'connected' => true,
            'title' => 'WhatsApp terhubung',
            'message' => 'Nomor pengirim aktif dan webhook sudah didaftarkan. Sistem siap mengirim notifikasi.',
            'device' => $deviceNumber,
            'name' => $deviceName,
        ];
    }

    private function registerWebhooksWith(string $token, string $secret, string $deviceNumber, string $deviceName): bool
    {
        $baseUrl = rtrim((string) config('app.url'), '/');

        return app(FonnteApiService::class)->updateDevice([
            'name' => $deviceName,
            'device' => $deviceNumber,
            'webhookstatus' => "{$baseUrl}/webhook/fonnte/{$secret}/status",
            'webhookconnect' => "{$baseUrl}/webhook/fonnte/{$secret}/device",
        ], $token);
    }
```

- [ ] **Step 4: Run test to verify it passes**

Run: `php artisan test --compact --filter=WaConnectionSwitchTokenTest`
Expected: PASS (6 tests).

- [ ] **Step 5: Commit**

```bash
vendor/bin/pint --dirty --format agent
git add app/Services/Wa/WaConnectionService.php tests/Feature/WaConnectionSwitchTokenTest.php
git commit -m "feat(wa): switchToken atomic, rotasi secret, registrasi webhook"
```

---

### Task 4: Guard nomor device + logging di webhook handler

**Files:**
- Modify: `app/Http/Controllers/FonnteWebhookController.php` (method `device`, ~lines 78-112)
- Test: `tests/Feature/FonnteWebhookTest.php` (add 3 tests)

**Interfaces:**
- Consumes: Redis key `wa:device:number` (nomor token aktif), set oleh `rememberDeviceProfile`.
- Produces: `device()` mengabaikan event yang `device`-nya tidak cocok dengan nomor aktif
  (kecuali nomor aktif masih kosong / bootstrap); mencatat `device` + `name` ke log.

- [ ] **Step 1: Write the failing test**

In `tests/Feature/FonnteWebhookTest.php`, add:

```php
    public function test_device_webhook_ignores_event_from_mismatched_number(): void
    {
        Redis::flushdb();
        Redis::set('wa:device:number', '628111');
        Redis::set('wa:breaker:state', 'closed');

        $this->postJson("/webhook/fonnte/{$this->secret}/device", [
            'device' => '628999',
            'status' => 'disconnect',
            'reason' => 'logged out',
        ])->assertOk();

        // Breaker tidak ikut terbuka oleh nomor asing, nomor aktif tidak ketimpa.
        $this->assertNotSame('open', Redis::get('wa:breaker:state'));
        $this->assertSame('628111', Redis::get('wa:device:number'));
    }

    public function test_device_webhook_processes_matching_number(): void
    {
        Redis::flushdb();
        Redis::set('wa:device:number', '628111');

        $this->postJson("/webhook/fonnte/{$this->secret}/device", [
            'device' => '628111',
            'status' => 'disconnect',
            'reason' => 'logged out',
        ])->assertOk();

        $this->assertSame('open', Redis::get('wa:breaker:state'));
    }

    public function test_device_webhook_processes_when_no_active_number_yet(): void
    {
        Redis::flushdb();

        $this->postJson("/webhook/fonnte/{$this->secret}/device", [
            'device' => '628111',
            'status' => 'connect',
        ])->assertOk();

        $this->assertSame('closed', Redis::get('wa:breaker:state'));
    }
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test --compact --filter=FonnteWebhookTest`
Expected: `test_device_webhook_ignores_event_from_mismatched_number` FAILS (breaker opens,
karena guard belum ada). Dua test lain mungkin sudah lulus.

- [ ] **Step 3: Isolate the existing connect test from stale Redis state**

The guard reads `wa:device:number` from shared Redis, which persists across tests in a run.
The existing `test_device_webhook_clears_circuit_on_connect` does not flush, so a leftover
active number from another test could make the guard reject its connect event. In
`tests/Feature/FonnteWebhookTest.php`, in that test, replace:

```php
        Redis::set('wa:breaker:state', 'open');
```
with:
```php
        Redis::flushdb();
        Redis::set('wa:breaker:state', 'open');
```

- [ ] **Step 4: Add guard + logging in device()**

In `app/Http/Controllers/FonnteWebhookController.php`, in `device()`, replace the block from
`$status = strtolower(...)` through the `Log::info('Fonnte device webhook received', [...]);`
call with:

```php
        $status = strtolower((string) $request->input('status', ''));
        $reason = (string) $request->input('reason', '');
        $device = $request->input('device');
        $name = $request->input('name');

        $activeNumber = (string) (Redis::get('wa:device:number') ?? '');
        $incoming = preg_replace('/\D+/', '', (string) $device);
        $known = preg_replace('/\D+/', '', $activeNumber);

        if ($known !== '' && $incoming !== '' && $known !== $incoming) {
            Log::warning('Fonnte device webhook ditolak: nomor tidak cocok', [
                'incoming' => $device,
                'active' => $activeNumber,
                'status' => $status,
                'ip' => $request->ip(),
            ]);

            return response()->json(['ok' => true]);
        }

        Log::info('Fonnte device webhook received', [
            'status' => $status,
            'reason' => $reason,
            'device' => $device,
            'name' => $name,
            'ip' => $request->ip(),
        ]);
```

The rest of `device()` (breaker open/close, `rememberDeviceProfile`) stays unchanged.

- [ ] **Step 5: Run tests to verify they pass**

Run: `php artisan test --compact --filter=FonnteWebhookTest`
Expected: PASS (all, including 3 new). Each new guard test starts with `Redis::flushdb()`;
the existing connect test now flushes too (Step 3), so no stale active number leaks.

- [ ] **Step 6: Commit**

```bash
vendor/bin/pint --dirty --format agent
git add app/Http/Controllers/FonnteWebhookController.php tests/Feature/FonnteWebhookTest.php
git commit -m "feat(wa): guard nomor device + logging di webhook handler"
```

---

### Task 5: UI aksi "Hubungkan WhatsApp" di SystemSettings

**Files:**
- Modify: `app/Filament/Admin/Pages/SystemSettings.php`
- Modify: `resources/views/filament/admin/pages/system-settings.blade.php`
- Test: `tests/Feature/SystemSettingsFonnteTest.php` (create)

**Interfaces:**
- Consumes: `WaConnectionService::switchToken(string $token): array` (Task 3).
- Produces: Filament header action `connectFonnte` dengan modal form berisi field token
  (password), `requiresConfirmation`, hasil ditampilkan via `Notification::make()->persistent()`
  agar tidak hilang sendiri.

Catatan keputusan: feedback memakai notifikasi persistent (bukan teks inline di modal),
karena modal Filament tertutup saat submit. Persistent notification memenuhi prinsip "jelas,
tidak hilang dalam 3 detik" dan tidak butuh wiring blade tambahan.

- [ ] **Step 1: Write the failing test**

Create `tests/Feature/SystemSettingsFonnteTest.php`:

```php
<?php

namespace Tests\Feature;

use App\Enums\SettingKey;
use App\Filament\Admin\Pages\SystemSettings;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Redis;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SystemSettingsFonnteTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Redis::flushdb();
        Role::firstOrCreate(['name' => 'admin']);
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $this->actingAs($admin);
    }

    public function test_connect_fonnte_action_saves_token_on_success(): void
    {
        Http::fake([
            'api.fonnte.com/device' => Http::response(['status' => true, 'device' => '628111', 'name' => 'RS', 'device_status' => 'connect']),
            'api.fonnte.com/update-device' => Http::response(['status' => true]),
        ]);

        Livewire::test(SystemSettings::class)
            ->callAction('connectFonnte', ['token' => 'rs-token']);

        $this->assertSame('rs-token', Setting::get(SettingKey::FonnteToken));
    }

    public function test_connect_fonnte_action_keeps_old_state_on_invalid_token(): void
    {
        Http::fake(['api.fonnte.com/device' => Http::response(['status' => false])]);

        Livewire::test(SystemSettings::class)
            ->callAction('connectFonnte', ['token' => 'bad']);

        $this->assertSame('', Setting::get(SettingKey::FonnteToken));
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test --compact --filter=SystemSettingsFonnteTest`
Expected: FAIL — action `connectFonnte` tidak ada.

- [ ] **Step 3: Add the action to the page**

In `app/Filament/Admin/Pages/SystemSettings.php`, add imports:
```php
use App\Services\Wa\WaConnectionService;
use Filament\Forms\Components\TextInput;
```

Add a method (e.g. after `save()`):

```php
    public function connectFonnteAction(): Action
    {
        return Action::make('connectFonnte')
            ->label('Hubungkan WhatsApp')
            ->icon('heroicon-o-link')
            ->color('primary')
            ->modalHeading('Hubungkan nomor WhatsApp')
            ->modalDescription('Masukkan token Fonnte. Sistem akan memvalidasi token, mendaftarkan webhook, dan membersihkan data nomor lama. Pesan tertahan dari nomor sebelumnya akan berhenti.')
            ->modalSubmitActionLabel('Simpan & Hubungkan')
            ->form([
                TextInput::make('token')
                    ->label('Token Fonnte')
                    ->password()
                    ->revealable()
                    ->required(),
            ])
            ->action(function (array $data): void {
                $result = app(WaConnectionService::class)->switchToken($data['token']);

                $notification = Notification::make()
                    ->title($result['title'])
                    ->body($result['message'])
                    ->persistent();

                $result['ok'] ? $notification->success() : $notification->danger();
                $notification->send();
            });
    }
```

Register it in `getHeaderActions()` so the button appears:

```php
    protected function getHeaderActions(): array
    {
        return [
            $this->connectFonnteAction(),
            Action::make('save')
                ->label('Simpan Pengaturan')
                ->icon('heroicon-o-check')
                ->color('primary')
                ->action('save'),
        ];
    }
```

- [ ] **Step 4: Add an informational section to the blade**

In `resources/views/filament/admin/pages/system-settings.blade.php`, before the closing
`</form>`, add a section that points admin to the header button:

```blade
        {{-- Integrasi WhatsApp --}}
        <x-filament::section>
            <x-slot name="heading">Integrasi WhatsApp (Fonnte)</x-slot>
            <x-slot name="description">Token mengatur nomor pengirim WhatsApp. Untuk mengganti akun atau nomor, gunakan tombol "Hubungkan WhatsApp" di kanan atas halaman ini.</x-slot>

            <p class="text-sm text-gray-600 dark:text-gray-300">
                Saat token diganti, sistem otomatis mendaftarkan ulang webhook ke akun baru dan
                membersihkan data nomor lama. Tidak perlu restart atau pengaturan manual lain.
            </p>
        </x-filament::section>
```

- [ ] **Step 5: Run test to verify it passes**

Run: `php artisan test --compact --filter=SystemSettingsFonnteTest`
Expected: PASS (2 tests).

- [ ] **Step 6: Commit**

```bash
vendor/bin/pint --dirty --format agent
git add app/Filament/Admin/Pages/SystemSettings.php resources/views/filament/admin/pages/system-settings.blade.php tests/Feature/SystemSettingsFonnteTest.php
git commit -m "feat(wa): aksi hubungkan WhatsApp di pengaturan sistem"
```

---

### Task 6: Regression run + dokumentasi CLAUDE.md

**Files:**
- Modify: `CLAUDE.md` (catatan implementasi)

- [ ] **Step 1: Run the WA-related suite**

Run: `php artisan test --compact --filter='Fonnte|WaConnection|SystemSettingsFonnte|SettingKeyFonnte|WaNotification'`
Expected: PASS semua. Kalau ada yang gagal, perbaiki sebelum lanjut.

- [ ] **Step 2: Add catatan implementasi to CLAUDE.md**

In `CLAUDE.md`, under "CATATAN IMPLEMENTASI", add:

```markdown
### 2026-06-29 — Fonnte Token Runtime Config
- Token & webhook secret pindah ke `settings` (`fonnte_token`, `fonnte_webhook_secret`), dibaca via `FonnteApiService::token()` / `::webhookSecret()` (Setting::get + fallback config). JANGAN baca `config('services.fonnte.*')` langsung di app code, dan JANGAN hydrate config saat boot (Horizon long-running akan beku).
- Ganti token via `WaConnectionService::switchToken()` (aksi "Hubungkan WhatsApp" di SystemSettings): validasi token ke Fonnte, generate secret baru, daftar webhook, baru simpan settings. Atomic, tidak ada state setengah jadi. Rotasi secret membuat webhook akun lama otomatis 403.
- Webhook `device()` menolak event dari nomor yang tidak cocok dengan nomor aktif (Redis `wa:device:number`), kecuali bootstrap.
```

- [ ] **Step 3: Commit**

```bash
git add CLAUDE.md
git commit -m "docs(wa): catatan fonnte token runtime config"
```

---

## Self-Review Notes

- **Spec coverage:** Settings source-of-truth (Task 1, 2) · centralized accessor + all
  call-sites (Task 2) · switchToken atomic flow + error table (Task 3) · secret rotation
  (Task 3, inherent) · webhook device guard + logging (Task 4) · UI section + action (Task 5)
  · "no restart" mechanism documented (Global Constraints + Task 6 CLAUDE.md). All covered.
- **Backward compat:** Existing `FonnteApiServiceTest` and `FonnteWebhookTest` keep passing
  because empty DB settings fall back to `config()`; `FonnteApiServiceTest` gains
  `RefreshDatabase` so the settings table exists under `:memory:`.
- **Device-disconnect nuance:** treated as success (webhook registered) with `connected=false`
  flag — consistent with spec section 6, made explicit in Task 3.
