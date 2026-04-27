# WA Notification Center Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Bangun modul notifikasi WhatsApp via Fonnte API — admin bisa kelola template, aturan pengiriman (siapa, kapan, kondisi), dan lihat riwayat kirim.

**Architecture:** `WaNotificationService` sebagai SSOT — semua trigger (scheduler, observer, manual) panggil service ini. Service resolve penerima dari rule, render template, cek idempotency, lalu dispatch `SendWaMessageJob` ke Horizon queue. Log setiap kirim ke `wa_send_logs`.

**Tech Stack:** Laravel 13, Filament v5, PostgreSQL (jsonb), Laravel Horizon, Fonnte API

**Spec:** `docs/superpowers/specs/2026-04-27-wa-notification-center-design.md`

---

## File Map

### Baru
- `app/Enums/WaEventType.php` — enum event types
- `app/Models/WaTemplate.php` — model template pesan
- `app/Models/WaNotificationRule.php` — model aturan pengiriman
- `app/Models/WaSendLog.php` — model log pengiriman
- `database/factories/WaTemplateFactory.php`
- `database/factories/WaNotificationRuleFactory.php`
- `database/factories/WaSendLogFactory.php`
- `database/migrations/2026_04_27_100000_create_wa_tables.php`
- `app/Services/WaNotificationService.php` — SSOT dispatch logic
- `app/Jobs/SendWaMessageJob.php` — hit Fonnte API, update log
- `app/Jobs/CheckWaScheduleJob.php` — daily scheduler untuk grace_period_reminder
- `app/Observers/SubmissionPeriodObserver.php` — trigger submission_opened
- `app/Filament/Admin/Resources/WaTemplateResource.php`
- `app/Filament/Admin/Resources/WaTemplateResource/Pages/ListWaTemplates.php`
- `app/Filament/Admin/Resources/WaTemplateResource/Pages/CreateWaTemplate.php`
- `app/Filament/Admin/Resources/WaTemplateResource/Pages/EditWaTemplate.php`
- `app/Filament/Admin/Resources/WaNotificationRuleResource.php`
- `app/Filament/Admin/Resources/WaNotificationRuleResource/Pages/ListWaNotificationRules.php`
- `app/Filament/Admin/Resources/WaNotificationRuleResource/Pages/CreateWaNotificationRule.php`
- `app/Filament/Admin/Resources/WaNotificationRuleResource/Pages/EditWaNotificationRule.php`
- `app/Filament/Admin/Pages/WaNotificationLog.php`
- `resources/views/filament/admin/pages/wa-notification-log.blade.php`
- `tests/Feature/Services/WaNotificationServiceTest.php`
- `tests/Feature/Jobs/SendWaMessageJobTest.php`
- `tests/Feature/Jobs/CheckWaScheduleJobTest.php`

### Dimodifikasi
- `config/services.php` — tambah Fonnte config
- `.env.example` — tambah `FONNTE_TOKEN=`
- `app/Jobs/LockSubmissionPeriodsJob.php` — trigger WA setelah lock
- `app/Providers/AppServiceProvider.php` — register SubmissionPeriodObserver
- `routes/console.php` — register CheckWaScheduleJob daily
- `app/Filament/Admin/Pages/MonitoringPengisian.php` — tambah manual trigger action

---

## Task 1: Config + Env

**Files:**
- Modify: `config/services.php`
- Modify: `.env.example`

- [ ] **Tambah Fonnte ke config/services.php**

```php
// Tambah di akhir array, sebelum closing ];
'fonnte' => [
    'token' => env('FONNTE_TOKEN'),
    'url'   => 'https://api.fonnte.com/send',
],
```

- [ ] **Tambah ke .env.example**

```
FONNTE_TOKEN=
```

- [ ] **Commit**

```bash
git add config/services.php .env.example
git commit -m "feat: add Fonnte API config"
```

---

## Task 2: Migration — 3 tabel WA

**Files:**
- Create: `database/migrations/2026_04_27_100000_create_wa_tables.php`

- [ ] **Buat migration**

```bash
php artisan make:migration create_wa_tables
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
        Schema::create('wa_templates', function (Blueprint $table) {
            $table->id();
            $table->string('event_type'); // WaEventType enum value
            $table->string('name');
            $table->text('body');
            $table->jsonb('available_vars')->default('[]');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('wa_notification_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('wa_template_id')->constrained('wa_templates')->cascadeOnDelete();
            $table->jsonb('recipients'); // {type: "pic"|"role"|"all_unit_users", roles?: [...]}
            $table->jsonb('timing')->nullable(); // {offset_days: -3, time: "08:00"} null = immediate
            $table->jsonb('conditions')->nullable(); // {only_incomplete: true} null = always
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('wa_send_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('wa_notification_rule_id')->nullable()->constrained('wa_notification_rules')->nullOnDelete();
            $table->foreignId('unit_id')->constrained('units')->cascadeOnDelete();
            $table->string('recipient_phone');
            $table->string('recipient_name');
            $table->text('message_sent');
            $table->string('status')->default('pending'); // pending, sent, failed
            $table->string('error_message')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wa_send_logs');
        Schema::dropIfExists('wa_notification_rules');
        Schema::dropIfExists('wa_templates');
    }
};
```

- [ ] **Jalankan migration**

```bash
php artisan migrate
```

Expected: 3 tabel baru terbuat tanpa error.

- [ ] **Commit**

```bash
git add database/migrations/
git commit -m "feat: add wa_templates, wa_notification_rules, wa_send_logs migrations"
```

---

## Task 3: Enum + Models + Factories

**Files:**
- Create: `app/Enums/WaEventType.php`
- Create: `app/Models/WaTemplate.php`
- Create: `app/Models/WaNotificationRule.php`
- Create: `app/Models/WaSendLog.php`
- Create: `database/factories/WaTemplateFactory.php`
- Create: `database/factories/WaNotificationRuleFactory.php`
- Create: `database/factories/WaSendLogFactory.php`

- [ ] **Buat app/Enums/WaEventType.php**

```php
<?php

namespace App\Enums;

enum WaEventType: string
{
    case GracePeriodReminder = 'grace_period_reminder';
    case SubmissionLocked    = 'submission_locked';
    case SubmissionOpened    = 'submission_opened';
    case ManualReminder      = 'manual_reminder';

    public function label(): string
    {
        return match($this) {
            self::GracePeriodReminder => 'Reminder Grace Period',
            self::SubmissionLocked    => 'Periode Dikunci',
            self::SubmissionOpened    => 'Periode Dibuka',
            self::ManualReminder      => 'Reminder Manual',
        };
    }

    public function availableVars(): array
    {
        return match($this) {
            self::GracePeriodReminder => ['unit_name', 'pic_name', 'deadline', 'month_year', 'incomplete_count'],
            self::SubmissionLocked    => ['unit_name', 'pic_name', 'month_year'],
            self::SubmissionOpened    => ['unit_name', 'pic_name', 'month_year'],
            self::ManualReminder      => ['unit_name', 'pic_name', 'deadline', 'month_year', 'incomplete_count'],
        };
    }
}
```

- [ ] **Buat app/Models/WaTemplate.php**

```php
<?php

namespace App\Models;

use App\Enums\WaEventType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['event_type', 'name', 'body', 'available_vars', 'is_active'])]
class WaTemplate extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'event_type'     => WaEventType::class,
            'available_vars' => 'array',
            'is_active'      => 'boolean',
        ];
    }

    public function rules(): HasMany
    {
        return $this->hasMany(WaNotificationRule::class);
    }
}
```

- [ ] **Buat app/Models/WaNotificationRule.php**

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['wa_template_id', 'recipients', 'timing', 'conditions', 'is_active'])]
class WaNotificationRule extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'recipients' => 'array',
            'timing'     => 'array',
            'conditions' => 'array',
            'is_active'  => 'boolean',
        ];
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(WaTemplate::class, 'wa_template_id');
    }

    public function logs(): HasMany
    {
        return $this->hasMany(WaSendLog::class);
    }
}
```

- [ ] **Buat app/Models/WaSendLog.php**

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['wa_notification_rule_id', 'unit_id', 'recipient_phone', 'recipient_name', 'message_sent', 'status', 'error_message', 'sent_at'])]
class WaSendLog extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'sent_at' => 'datetime',
        ];
    }

    public function rule(): BelongsTo
    {
        return $this->belongsTo(WaNotificationRule::class, 'wa_notification_rule_id');
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }
}
```

- [ ] **Buat database/factories/WaTemplateFactory.php**

```php
<?php

namespace Database\Factories;

use App\Enums\WaEventType;
use App\Models\WaTemplate;
use Illuminate\Database\Eloquent\Factories\Factory;

class WaTemplateFactory extends Factory
{
    protected $model = WaTemplate::class;

    public function definition(): array
    {
        $eventType = fake()->randomElement(WaEventType::cases());

        return [
            'event_type'     => $eventType,
            'name'           => fake()->sentence(3),
            'body'           => 'Halo {{unit_name}}, reminder pengisian data bulan {{month_year}}.',
            'available_vars' => $eventType->availableVars(),
            'is_active'      => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(['is_active' => false]);
    }

    public function forEvent(WaEventType $event): static
    {
        return $this->state([
            'event_type'     => $event,
            'available_vars' => $event->availableVars(),
        ]);
    }
}
```

- [ ] **Buat database/factories/WaNotificationRuleFactory.php**

```php
<?php

namespace Database\Factories;

use App\Models\WaNotificationRule;
use App\Models\WaTemplate;
use Illuminate\Database\Eloquent\Factories\Factory;

class WaNotificationRuleFactory extends Factory
{
    protected $model = WaNotificationRule::class;

    public function definition(): array
    {
        return [
            'wa_template_id' => WaTemplate::factory(),
            'recipients'     => ['type' => 'pic'],
            'timing'         => null,
            'conditions'     => null,
            'is_active'      => true,
        ];
    }

    public function withTiming(int $offsetDays, string $time = '08:00'): static
    {
        return $this->state(['timing' => ['offset_days' => $offsetDays, 'time' => $time]]);
    }

    public function onlyIncomplete(): static
    {
        return $this->state(['conditions' => ['only_incomplete' => true]]);
    }

    public function inactive(): static
    {
        return $this->state(['is_active' => false]);
    }
}
```

- [ ] **Buat database/factories/WaSendLogFactory.php**

```php
<?php

namespace Database\Factories;

use App\Models\Unit;
use App\Models\WaNotificationRule;
use App\Models\WaSendLog;
use Illuminate\Database\Eloquent\Factories\Factory;

class WaSendLogFactory extends Factory
{
    protected $model = WaSendLog::class;

    public function definition(): array
    {
        return [
            'wa_notification_rule_id' => WaNotificationRule::factory(),
            'unit_id'                 => Unit::factory(),
            'recipient_phone'         => '628' . fake()->numerify('#########'),
            'recipient_name'          => fake()->name(),
            'message_sent'            => fake()->paragraph(),
            'status'                  => 'sent',
            'error_message'           => null,
            'sent_at'                 => now(),
        ];
    }

    public function failed(string $error = 'API error'): static
    {
        return $this->state(['status' => 'failed', 'error_message' => $error, 'sent_at' => null]);
    }
}
```

- [ ] **Commit**

```bash
git add app/Enums/ app/Models/WaTemplate.php app/Models/WaNotificationRule.php app/Models/WaSendLog.php database/factories/WaTemplateFactory.php database/factories/WaNotificationRuleFactory.php database/factories/WaSendLogFactory.php
git commit -m "feat: add WaEventType enum, WA models and factories"
```

---

## Task 4: WaNotificationService + Tests

**Files:**
- Create: `app/Services/WaNotificationService.php`
- Create: `tests/Feature/Services/WaNotificationServiceTest.php`

- [ ] **Tulis failing tests dulu**

```php
<?php

namespace Tests\Feature\Services;

use App\Enums\WaEventType;
use App\Jobs\SendWaMessageJob;
use App\Models\Unit;
use App\Models\User;
use App\Models\WaNotificationRule;
use App\Models\WaTemplate;
use App\Models\WaSendLog;
use App\Services\WaNotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class WaNotificationServiceTest extends TestCase
{
    use RefreshDatabase;

    private WaNotificationService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new WaNotificationService();
    }

    public function test_dispatch_skips_when_fonnte_token_empty(): void
    {
        config(['services.fonnte.token' => null]);

        $unit = Unit::factory()->create();
        $template = WaTemplate::factory()->forEvent(WaEventType::ManualReminder)->create();
        WaNotificationRule::factory()->create(['wa_template_id' => $template->id]);

        Queue::fake();

        $this->service->dispatchForUnit(WaEventType::ManualReminder, $unit, []);

        Queue::assertNothingPushed();
    }

    public function test_dispatch_skips_inactive_rules(): void
    {
        config(['services.fonnte.token' => 'test-token']);

        $unit = Unit::factory()->create();
        $template = WaTemplate::factory()->forEvent(WaEventType::ManualReminder)->create();
        WaNotificationRule::factory()->inactive()->create(['wa_template_id' => $template->id]);

        Queue::fake();

        $this->service->dispatchForUnit(WaEventType::ManualReminder, $unit, []);

        Queue::assertNothingPushed();
    }

    public function test_dispatch_renders_template_variables(): void
    {
        config(['services.fonnte.token' => 'test-token']);

        $pic = User::factory()->create(['name' => 'Budi', 'phone_number' => '081234567890']);
        $unit = Unit::factory()->create(['name' => 'IGD', 'pic_user_id' => $pic->id]);
        $template = WaTemplate::factory()->forEvent(WaEventType::ManualReminder)->create([
            'body' => 'Halo {{unit_name}}, PIC: {{pic_name}}.',
        ]);
        WaNotificationRule::factory()->create([
            'wa_template_id' => $template->id,
            'recipients'     => ['type' => 'pic'],
        ]);

        Queue::fake();

        $this->service->dispatchForUnit(WaEventType::ManualReminder, $unit, [
            'unit_name' => 'IGD',
            'pic_name'  => 'Budi',
        ]);

        Queue::assertPushed(SendWaMessageJob::class, function ($job) {
            return str_contains($job->message, 'IGD') && str_contains($job->message, 'Budi');
        });
    }

    public function test_dispatch_skips_idempotent_send_same_rule_unit_today(): void
    {
        config(['services.fonnte.token' => 'test-token']);

        $pic = User::factory()->create(['phone_number' => '081234567890']);
        $unit = Unit::factory()->create(['pic_user_id' => $pic->id]);
        $template = WaTemplate::factory()->forEvent(WaEventType::ManualReminder)->create();
        $rule = WaNotificationRule::factory()->create(['wa_template_id' => $template->id, 'recipients' => ['type' => 'pic']]);

        // Sudah ada log sent untuk rule + unit + hari ini
        WaSendLog::factory()->create([
            'wa_notification_rule_id' => $rule->id,
            'unit_id'                 => $unit->id,
            'status'                  => 'sent',
            'sent_at'                 => now(),
        ]);

        Queue::fake();

        $this->service->dispatchForUnit(WaEventType::ManualReminder, $unit, []);

        Queue::assertNothingPushed();
    }

    public function test_dispatch_skips_recipient_without_phone(): void
    {
        config(['services.fonnte.token' => 'test-token']);

        $pic = User::factory()->create(['phone_number' => null]);
        $unit = Unit::factory()->create(['pic_user_id' => $pic->id]);
        $template = WaTemplate::factory()->forEvent(WaEventType::ManualReminder)->create();
        WaNotificationRule::factory()->create([
            'wa_template_id' => $template->id,
            'recipients'     => ['type' => 'pic'],
        ]);

        Queue::fake();

        $this->service->dispatchForUnit(WaEventType::ManualReminder, $unit, []);

        Queue::assertNothingPushed();

        $this->assertDatabaseHas('wa_send_logs', [
            'unit_id'       => $unit->id,
            'status'        => 'failed',
            'error_message' => 'no_phone_number',
        ]);
    }

    public function test_dispatch_skips_unit_without_pic(): void
    {
        config(['services.fonnte.token' => 'test-token']);

        $unit = Unit::factory()->create(['pic_user_id' => null]);
        $template = WaTemplate::factory()->forEvent(WaEventType::ManualReminder)->create();
        WaNotificationRule::factory()->create([
            'wa_template_id' => $template->id,
            'recipients'     => ['type' => 'pic'],
        ]);

        Queue::fake();

        $this->service->dispatchForUnit(WaEventType::ManualReminder, $unit, []);

        Queue::assertNothingPushed();

        $this->assertDatabaseHas('wa_send_logs', [
            'unit_id'       => $unit->id,
            'status'        => 'failed',
            'error_message' => 'no_pic',
        ]);
    }
}
```

- [ ] **Jalankan tests — pastikan FAIL**

```bash
php artisan test tests/Feature/Services/WaNotificationServiceTest.php
```

Expected: error `Class "App\Services\WaNotificationService" not found`

- [ ] **Buat app/Services/WaNotificationService.php**

```php
<?php

namespace App\Services;

use App\Enums\WaEventType;
use App\Jobs\SendWaMessageJob;
use App\Models\Unit;
use App\Models\WaNotificationRule;
use App\Models\WaSendLog;
use App\Models\WaTemplate;
use Illuminate\Support\Facades\Log;

class WaNotificationService
{
    public function dispatchForUnit(WaEventType $event, Unit $unit, array $context): void
    {
        if (empty(config('services.fonnte.token'))) {
            Log::warning('WaNotificationService: FONNTE_TOKEN not configured');
            return;
        }

        $rules = WaNotificationRule::query()
            ->where('is_active', true)
            ->whereHas('template', fn ($q) => $q->where('event_type', $event->value)->where('is_active', true))
            ->with('template')
            ->get();

        foreach ($rules as $rule) {
            $recipients = $this->resolveRecipients($rule, $unit);

            foreach ($recipients as $recipient) {
                $this->processRecipient($rule, $unit, $recipient, $context);
            }
        }
    }

    private function resolveRecipients(WaNotificationRule $rule, Unit $unit): array
    {
        $type = $rule->recipients['type'] ?? 'pic';

        return match($type) {
            'pic'            => $this->resolvePicRecipient($unit),
            'all_unit_users' => $this->resolveAllUnitUsers($unit),
            'role'           => $this->resolveByRole($unit, $rule->recipients['roles'] ?? []),
            default          => [],
        };
    }

    private function resolvePicRecipient(Unit $unit): array
    {
        if (! $unit->pic_user_id) {
            return [['user' => null, 'error' => 'no_pic']];
        }

        $pic = $unit->picUser;

        return [['user' => $pic, 'error' => null]];
    }

    private function resolveAllUnitUsers(Unit $unit): array
    {
        return $unit->users->map(fn ($u) => ['user' => $u, 'error' => null])->toArray();
    }

    private function resolveByRole(Unit $unit, array $roles): array
    {
        return $unit->users
            ->filter(fn ($u) => $u->hasAnyRole($roles))
            ->map(fn ($u) => ['user' => $u, 'error' => null])
            ->values()
            ->toArray();
    }

    private function processRecipient(WaNotificationRule $rule, Unit $unit, array $recipient, array $context): void
    {
        if ($recipient['error']) {
            WaSendLog::create([
                'wa_notification_rule_id' => $rule->id,
                'unit_id'                 => $unit->id,
                'recipient_phone'         => '',
                'recipient_name'          => '',
                'message_sent'            => '',
                'status'                  => 'failed',
                'error_message'           => $recipient['error'],
            ]);
            return;
        }

        $user = $recipient['user'];

        if (empty($user->phone_number)) {
            WaSendLog::create([
                'wa_notification_rule_id' => $rule->id,
                'unit_id'                 => $unit->id,
                'recipient_phone'         => '',
                'recipient_name'          => $user->name,
                'message_sent'            => '',
                'status'                  => 'failed',
                'error_message'           => 'no_phone_number',
            ]);
            return;
        }

        // Idempotency: skip jika sudah sent hari ini untuk rule + unit yang sama
        $alreadySent = WaSendLog::where('wa_notification_rule_id', $rule->id)
            ->where('unit_id', $unit->id)
            ->where('status', 'sent')
            ->whereDate('sent_at', today())
            ->exists();

        if ($alreadySent) {
            return;
        }

        $message = $this->renderTemplate($rule->template->body, $context);
        $phone   = $this->normalizePhone($user->phone_number);

        $log = WaSendLog::create([
            'wa_notification_rule_id' => $rule->id,
            'unit_id'                 => $unit->id,
            'recipient_phone'         => $phone,
            'recipient_name'          => $user->name,
            'message_sent'            => $message,
            'status'                  => 'pending',
        ]);

        SendWaMessageJob::dispatch($log->id, $phone, $message);
    }

    private function renderTemplate(string $body, array $context): string
    {
        foreach ($context as $key => $value) {
            $body = str_replace('{{' . $key . '}}', $value ?? '', $body);
        }
        return $body;
    }

    private function normalizePhone(string $phone): string
    {
        $phone = preg_replace('/\D/', '', $phone);

        if (str_starts_with($phone, '0')) {
            $phone = '62' . substr($phone, 1);
        }

        return $phone;
    }
}
```

- [ ] **Jalankan tests — pastikan PASS**

```bash
php artisan test tests/Feature/Services/WaNotificationServiceTest.php
```

Expected: semua PASS

- [ ] **Commit**

```bash
git add app/Services/WaNotificationService.php tests/Feature/Services/WaNotificationServiceTest.php
git commit -m "feat: add WaNotificationService with recipient resolution and idempotency"
```

---

## Task 5: SendWaMessageJob + Tests

**Files:**
- Create: `app/Jobs/SendWaMessageJob.php`
- Create: `tests/Feature/Jobs/SendWaMessageJobTest.php`

- [ ] **Tulis failing tests**

```php
<?php

namespace Tests\Feature\Jobs;

use App\Jobs\SendWaMessageJob;
use App\Models\Unit;
use App\Models\WaNotificationRule;
use App\Models\WaSendLog;
use App\Models\WaTemplate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SendWaMessageJobTest extends TestCase
{
    use RefreshDatabase;

    public function test_job_updates_log_to_sent_on_success(): void
    {
        Http::fake([
            'api.fonnte.com/*' => Http::response(['status' => true], 200),
        ]);
        config(['services.fonnte.token' => 'test-token']);

        $log = WaSendLog::factory()->create(['status' => 'pending', 'sent_at' => null]);

        (new SendWaMessageJob($log->id, '6281234567890', 'Test message'))->handle();

        $this->assertDatabaseHas('wa_send_logs', [
            'id'     => $log->id,
            'status' => 'sent',
        ]);
        $this->assertNotNull($log->fresh()->sent_at);
    }

    public function test_job_updates_log_to_failed_on_api_error(): void
    {
        Http::fake([
            'api.fonnte.com/*' => Http::response(['reason' => 'invalid token'], 400),
        ]);
        config(['services.fonnte.token' => 'test-token']);

        $log = WaSendLog::factory()->create(['status' => 'pending', 'sent_at' => null]);

        $job = new SendWaMessageJob($log->id, '6281234567890', 'Test message');

        // Job harus throw exception supaya Horizon retry
        $this->expectException(\RuntimeException::class);

        $job->handle();

        $this->assertDatabaseHas('wa_send_logs', [
            'id'     => $log->id,
            'status' => 'failed',
        ]);
    }

    public function test_job_sends_correct_payload_to_fonnte(): void
    {
        Http::fake([
            'api.fonnte.com/*' => Http::response(['status' => true], 200),
        ]);
        config(['services.fonnte.token' => 'secret-token', 'services.fonnte.url' => 'https://api.fonnte.com/send']);

        $log = WaSendLog::factory()->create(['status' => 'pending']);

        (new SendWaMessageJob($log->id, '6281234567890', 'Hello unit!'))->handle();

        Http::assertSent(function ($request) {
            return $request->url() === 'https://api.fonnte.com/send'
                && $request->header('Authorization')[0] === 'secret-token'
                && $request['target'] === '6281234567890'
                && $request['message'] === 'Hello unit!';
        });
    }
}
```

- [ ] **Jalankan tests — pastikan FAIL**

```bash
php artisan test tests/Feature/Jobs/SendWaMessageJobTest.php
```

Expected: error `Class "App\Jobs\SendWaMessageJob" not found`

- [ ] **Buat app/Jobs/SendWaMessageJob.php**

```php
<?php

namespace App\Jobs;

use App\Models\WaSendLog;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Http;

class SendWaMessageJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public function __construct(
        public readonly int $logId,
        public readonly string $phone,
        public readonly string $message,
    ) {}

    public function handle(): void
    {
        $response = Http::withHeaders([
            'Authorization' => config('services.fonnte.token'),
        ])->post(config('services.fonnte.url'), [
            'target'      => $this->phone,
            'message'     => $this->message,
            'countryCode' => '62',
        ]);

        $log = WaSendLog::find($this->logId);

        if (! $log) {
            return;
        }

        if ($response->successful() && ($response->json('status') === true)) {
            $log->update(['status' => 'sent', 'sent_at' => now()]);
        } else {
            $errorMsg = $response->json('reason') ?? $response->body();
            $log->update(['status' => 'failed', 'error_message' => $errorMsg]);
            throw new \RuntimeException("Fonnte API error: {$errorMsg}");
        }
    }
}
```

- [ ] **Jalankan tests — pastikan PASS**

```bash
php artisan test tests/Feature/Jobs/SendWaMessageJobTest.php
```

Expected: semua PASS

- [ ] **Commit**

```bash
git add app/Jobs/SendWaMessageJob.php tests/Feature/Jobs/SendWaMessageJobTest.php
git commit -m "feat: add SendWaMessageJob with Fonnte API integration"
```

---

## Task 6: CheckWaScheduleJob + Scheduler Registration + Tests

**Files:**
- Create: `app/Jobs/CheckWaScheduleJob.php`
- Create: `tests/Feature/Jobs/CheckWaScheduleJobTest.php`
- Modify: `routes/console.php`

- [ ] **Tulis failing tests**

```php
<?php

namespace Tests\Feature\Jobs;

use App\Enums\WaEventType;
use App\Jobs\CheckWaScheduleJob;
use App\Jobs\SendWaMessageJob;
use App\Models\SubmissionPeriod;
use App\Models\Unit;
use App\Models\User;
use App\Models\WaNotificationRule;
use App\Models\WaTemplate;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class CheckWaScheduleJobTest extends TestCase
{
    use RefreshDatabase;

    public function test_dispatches_for_unit_when_today_matches_offset(): void
    {
        config(['services.fonnte.token' => 'test-token']);
        Queue::fake();

        // Deadline grace period: 5 hari setelah akhir bulan April = 5 Mei
        // Rule: offset_days = -3 → kirim pada 2 Mei
        Carbon::setTestNow('2026-05-02 08:00:00');

        $pic = User::factory()->create(['phone_number' => '081234567890']);
        $unit = Unit::factory()->create(['pic_user_id' => $pic->id]);

        SubmissionPeriod::factory()->create([
            'unit_id'      => $unit->id,
            'period_month' => 4,
            'period_year'  => 2026,
            'is_open'      => true,
        ]);

        $template = WaTemplate::factory()->forEvent(WaEventType::GracePeriodReminder)->create([
            'body' => 'Reminder {{unit_name}} deadline {{deadline}}',
        ]);
        WaNotificationRule::factory()->withTiming(-3, '08:00')->create([
            'wa_template_id' => $template->id,
            'recipients'     => ['type' => 'pic'],
        ]);

        (new CheckWaScheduleJob())->handle();

        Queue::assertPushed(SendWaMessageJob::class);
    }

    public function test_does_not_dispatch_when_today_does_not_match_offset(): void
    {
        config(['services.fonnte.token' => 'test-token']);
        Queue::fake();

        // Deadline: 5 Mei. Rule: H-3 = 2 Mei. Today = 1 Mei → tidak cocok
        Carbon::setTestNow('2026-05-01 08:00:00');

        $pic = User::factory()->create(['phone_number' => '081234567890']);
        $unit = Unit::factory()->create(['pic_user_id' => $pic->id]);

        SubmissionPeriod::factory()->create([
            'unit_id'      => $unit->id,
            'period_month' => 4,
            'period_year'  => 2026,
            'is_open'      => true,
        ]);

        $template = WaTemplate::factory()->forEvent(WaEventType::GracePeriodReminder)->create();
        WaNotificationRule::factory()->withTiming(-3, '08:00')->create([
            'wa_template_id' => $template->id,
        ]);

        (new CheckWaScheduleJob())->handle();

        Queue::assertNothingPushed();
    }

    public function test_does_not_dispatch_for_locked_periods(): void
    {
        config(['services.fonnte.token' => 'test-token']);
        Queue::fake();

        Carbon::setTestNow('2026-05-02 08:00:00');

        $pic = User::factory()->create(['phone_number' => '081234567890']);
        $unit = Unit::factory()->create(['pic_user_id' => $pic->id]);

        // Period sudah dikunci
        SubmissionPeriod::factory()->create([
            'unit_id'      => $unit->id,
            'period_month' => 4,
            'period_year'  => 2026,
            'is_open'      => false,
        ]);

        $template = WaTemplate::factory()->forEvent(WaEventType::GracePeriodReminder)->create();
        WaNotificationRule::factory()->withTiming(-3)->create(['wa_template_id' => $template->id]);

        (new CheckWaScheduleJob())->handle();

        Queue::assertNothingPushed();
    }
}
```

- [ ] **Jalankan tests — pastikan FAIL**

```bash
php artisan test tests/Feature/Jobs/CheckWaScheduleJobTest.php
```

Expected: error `Class "App\Jobs\CheckWaScheduleJob" not found`

- [ ] **Buat app/Jobs/CheckWaScheduleJob.php**

```php
<?php

namespace App\Jobs;

use App\Enums\WaEventType;
use App\Models\Setting;
use App\Models\SubmissionPeriod;
use App\Models\WaNotificationRule;
use App\Services\WaNotificationService;
use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class CheckWaScheduleJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function handle(WaNotificationService $service): void
    {
        $graceDays = (int) Setting::where('key', 'grace_period_days')->value('value') ?: 5;

        $rules = WaNotificationRule::query()
            ->where('is_active', true)
            ->whereNotNull('timing')
            ->whereHas('template', fn ($q) =>
                $q->where('event_type', WaEventType::GracePeriodReminder->value)->where('is_active', true)
            )
            ->with('template')
            ->get();

        if ($rules->isEmpty()) {
            return;
        }

        // Cek semua open submission periods
        SubmissionPeriod::where('is_open', true)->with('unit.picUser')->chunk(100, function ($periods) use ($rules, $graceDays, $service) {
            foreach ($periods as $period) {
                // Deadline = awal bulan berikutnya + graceDays - 1
                $deadline = Carbon::create($period->period_year, $period->period_month, 1)
                    ->addMonth()
                    ->addDays($graceDays - 1)
                    ->startOfDay();

                foreach ($rules as $rule) {
                    $offsetDays = $rule->timing['offset_days'] ?? 0;
                    $targetDate = $deadline->copy()->addDays($offsetDays)->startOfDay();

                    if (! today()->equalTo($targetDate)) {
                        continue;
                    }

                    $context = [
                        'unit_name'        => $period->unit->name,
                        'pic_name'         => $period->unit->picUser?->name ?? '-',
                        'deadline'         => $deadline->format('d/m/Y'),
                        'month_year'       => Carbon::create($period->period_year, $period->period_month)->translatedFormat('F Y'),
                        'incomplete_count' => '', // bisa ditambah kalkulasi nanti
                    ];

                    $service->dispatchForUnit(WaEventType::GracePeriodReminder, $period->unit, $context);
                }
            }
        });
    }
}
```

- [ ] **Jalankan tests — pastikan PASS**

```bash
php artisan test tests/Feature/Jobs/CheckWaScheduleJobTest.php
```

Expected: semua PASS

- [ ] **Daftarkan ke scheduler di routes/console.php**

Tambah baris berikut setelah baris `LockSubmissionPeriodsJob`:

```php
use App\Jobs\CheckWaScheduleJob;

// ... existing schedules ...
Schedule::job(new CheckWaScheduleJob())->dailyAt('08:00');
```

- [ ] **Commit**

```bash
git add app/Jobs/CheckWaScheduleJob.php tests/Feature/Jobs/CheckWaScheduleJobTest.php routes/console.php
git commit -m "feat: add CheckWaScheduleJob for grace period WA reminders"
```

---

## Task 7: Integrasi LockSubmissionPeriodsJob + SubmissionPeriodObserver

**Files:**
- Modify: `app/Jobs/LockSubmissionPeriodsJob.php`
- Create: `app/Observers/SubmissionPeriodObserver.php`
- Modify: `app/Providers/AppServiceProvider.php`

- [ ] **Modifikasi LockSubmissionPeriodsJob — trigger WA setelah lock**

Ubah bagian `$period->update(...)` di `LockSubmissionPeriodsJob.php`:

```php
// Tambah use statement di atas
use App\Enums\WaEventType;
use App\Services\WaNotificationService;

// Di dalam handle(), setelah if ($now->greaterThanOrEqualTo($cutoffDate)):
if ($now->greaterThanOrEqualTo($cutoffDate)) {
    $period->update([
        'is_open'   => false,
        'locked_at' => $now,
    ]);

    // Trigger WA notification
    $period->load('unit.picUser');
    if ($period->unit) {
        $monthYear = \Carbon\Carbon::create($period->period_year, $period->period_month)->translatedFormat('F Y');
        app(WaNotificationService::class)->dispatchForUnit(
            WaEventType::SubmissionLocked,
            $period->unit,
            [
                'unit_name'  => $period->unit->name,
                'pic_name'   => $period->unit->picUser?->name ?? '-',
                'month_year' => $monthYear,
            ]
        );
    }
}
```

- [ ] **Buat app/Observers/SubmissionPeriodObserver.php**

```php
<?php

namespace App\Observers;

use App\Enums\WaEventType;
use App\Models\SubmissionPeriod;
use App\Services\WaNotificationService;
use Carbon\Carbon;

class SubmissionPeriodObserver
{
    public function updated(SubmissionPeriod $period): void
    {
        // Trigger hanya saat is_open berubah dari false → true
        if (! $period->wasChanged('is_open') || ! $period->is_open) {
            return;
        }

        $period->load('unit.picUser');

        if (! $period->unit) {
            return;
        }

        $monthYear = Carbon::create($period->period_year, $period->period_month)->translatedFormat('F Y');

        app(WaNotificationService::class)->dispatchForUnit(
            WaEventType::SubmissionOpened,
            $period->unit,
            [
                'unit_name'  => $period->unit->name,
                'pic_name'   => $period->unit->picUser?->name ?? '-',
                'month_year' => $monthYear,
            ]
        );
    }
}
```

- [ ] **Register observer di AppServiceProvider.php**

Tambah di `boot()`:

```php
use App\Models\SubmissionPeriod;
use App\Observers\SubmissionPeriodObserver;

// Di dalam boot():
SubmissionPeriod::observe(SubmissionPeriodObserver::class);
```

- [ ] **Commit**

```bash
git add app/Jobs/LockSubmissionPeriodsJob.php app/Observers/SubmissionPeriodObserver.php app/Providers/AppServiceProvider.php
git commit -m "feat: trigger WA on submission lock and open events"
```

---

## Task 8: WaTemplateResource (Filament)

**Files:**
- Create: `app/Filament/Admin/Resources/WaTemplateResource.php`
- Create: `app/Filament/Admin/Resources/WaTemplateResource/Pages/ListWaTemplates.php`
- Create: `app/Filament/Admin/Resources/WaTemplateResource/Pages/CreateWaTemplate.php`
- Create: `app/Filament/Admin/Resources/WaTemplateResource/Pages/EditWaTemplate.php`

- [ ] **Buat WaTemplateResource.php**

```php
<?php

namespace App\Filament\Admin\Resources;

use App\Enums\WaEventType;
use App\Filament\Admin\Resources\WaTemplateResource\Pages;
use App\Models\WaTemplate;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Forms\Components\Select;

class WaTemplateResource extends Resource
{
    protected static ?string $model = WaTemplate::class;

    protected static \BackedEnum|string|null $navigationIcon = 'heroicon-o-chat-bubble-left-ellipsis';

    protected static ?string $modelLabel = 'Template WA';

    protected static ?string $pluralModelLabel = 'Template WA';

    protected static ?string $navigationLabel = 'Template Pesan';

    protected static \UnitEnum|string|null $navigationGroup = 'Notifikasi WA';

    protected static ?int $navigationSort = 1;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Informasi Template')->schema([
                Select::make('event_type')
                    ->label('Jenis Event')
                    ->options(collect(WaEventType::cases())->mapWithKeys(fn ($e) => [$e->value => $e->label()]))
                    ->required()
                    ->live()
                    ->afterStateUpdated(function ($state, $set) {
                        if ($state) {
                            $event = WaEventType::from($state);
                            $set('available_vars', $event->availableVars());
                        }
                    }),

                TextInput::make('name')
                    ->label('Nama Template')
                    ->required()
                    ->maxLength(255),

                Toggle::make('is_active')
                    ->label('Aktif')
                    ->default(true),
            ]),

            Section::make('Isi Pesan')->schema([
                Placeholder::make('vars_hint')
                    ->label('Variabel Tersedia')
                    ->content(fn ($get) => collect($get('available_vars') ?? [])
                        ->map(fn ($v) => '{{' . $v . '}}')
                        ->join(' · ')
                    ),

                Textarea::make('body')
                    ->label('Teks Pesan')
                    ->required()
                    ->rows(6)
                    ->helperText('Gunakan variabel di atas untuk menyisipkan data dinamis.'),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('Nama Template')->searchable(),
                TextColumn::make('event_type')->label('Event')->formatStateUsing(fn ($state) => $state->label()),
                IconColumn::make('is_active')->label('Aktif')->boolean(),
                TextColumn::make('rules_count')->label('Aturan')->counts('rules'),
                TextColumn::make('updated_at')->label('Diperbarui')->since(),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()->requiresConfirmation(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index'  => Pages\ListWaTemplates::route('/'),
            'create' => Pages\CreateWaTemplate::route('/create'),
            'edit'   => Pages\EditWaTemplate::route('/{record}/edit'),
        ];
    }
}
```

- [ ] **Buat Pages**

`app/Filament/Admin/Resources/WaTemplateResource/Pages/ListWaTemplates.php`:
```php
<?php

namespace App\Filament\Admin\Resources\WaTemplateResource\Pages;

use App\Filament\Admin\Resources\WaTemplateResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListWaTemplates extends ListRecords
{
    protected static string $resource = WaTemplateResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
```

`app/Filament/Admin/Resources/WaTemplateResource/Pages/CreateWaTemplate.php`:
```php
<?php

namespace App\Filament\Admin\Resources\WaTemplateResource\Pages;

use App\Filament\Admin\Resources\WaTemplateResource;
use Filament\Resources\Pages\CreateRecord;

class CreateWaTemplate extends CreateRecord
{
    protected static string $resource = WaTemplateResource::class;
}
```

`app/Filament/Admin/Resources/WaTemplateResource/Pages/EditWaTemplate.php`:
```php
<?php

namespace App\Filament\Admin\Resources\WaTemplateResource\Pages;

use App\Filament\Admin\Resources\WaTemplateResource;
use Filament\Resources\Pages\EditRecord;

class EditWaTemplate extends EditRecord
{
    protected static string $resource = WaTemplateResource::class;
}
```

- [ ] **Verifikasi tidak ada PHP error**

```bash
php artisan route:list | grep wa-templates
```

Expected: route `/admin/wa-templates` muncul

- [ ] **Commit**

```bash
git add app/Filament/Admin/Resources/WaTemplateResource.php app/Filament/Admin/Resources/WaTemplateResource/
git commit -m "feat: add WaTemplateResource for managing WA message templates"
```

---

## Task 9: WaNotificationRuleResource (Filament)

**Files:**
- Create: `app/Filament/Admin/Resources/WaNotificationRuleResource.php`
- Create: `app/Filament/Admin/Resources/WaNotificationRuleResource/Pages/ListWaNotificationRules.php`
- Create: `app/Filament/Admin/Resources/WaNotificationRuleResource/Pages/CreateWaNotificationRule.php`
- Create: `app/Filament/Admin/Resources/WaNotificationRuleResource/Pages/EditWaNotificationRule.php`

- [ ] **Buat WaNotificationRuleResource.php**

```php
<?php

namespace App\Filament\Admin\Resources;

use App\Filament\Admin\Resources\WaNotificationRuleResource\Pages;
use App\Models\WaTemplate;
use App\Models\WaNotificationRule;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class WaNotificationRuleResource extends Resource
{
    protected static ?string $model = WaNotificationRule::class;

    protected static \BackedEnum|string|null $navigationIcon = 'heroicon-o-cog-6-tooth';

    protected static ?string $modelLabel = 'Aturan Pengiriman';

    protected static ?string $pluralModelLabel = 'Aturan Pengiriman';

    protected static ?string $navigationLabel = 'Aturan Pengiriman';

    protected static \UnitEnum|string|null $navigationGroup = 'Notifikasi WA';

    protected static ?int $navigationSort = 2;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Template & Status')->schema([
                Select::make('wa_template_id')
                    ->label('Template Pesan')
                    ->options(
                        WaTemplate::where('is_active', true)
                            ->get()
                            ->mapWithKeys(fn ($t) => [$t->id => "[{$t->event_type->label()}] {$t->name}"])
                    )
                    ->required()
                    ->searchable(),

                Toggle::make('is_active')
                    ->label('Aktif')
                    ->default(true),
            ]),

            Section::make('Penerima')->schema([
                Select::make('recipients_type')
                    ->label('Jenis Penerima')
                    ->options([
                        'pic'            => 'PIC Unit',
                        'all_unit_users' => 'Semua User Unit',
                        'role'           => 'Berdasarkan Role',
                    ])
                    ->default('pic')
                    ->required()
                    ->live()
                    ->dehydrated(false)
                    ->afterStateHydrated(fn ($component, $record) =>
                        $component->state($record?->recipients['type'] ?? 'pic')
                    ),

                CheckboxList::make('recipients_roles')
                    ->label('Role Penerima')
                    ->options([
                        'unit_operator' => 'Operator Unit',
                        'unit_manager'  => 'Manajer Unit',
                    ])
                    ->dehydrated(false)
                    ->visible(fn ($get) => $get('recipients_type') === 'role')
                    ->afterStateHydrated(fn ($component, $record) =>
                        $component->state($record?->recipients['roles'] ?? [])
                    ),
            ]),

            Section::make('Jadwal Pengiriman')->schema([
                TextInput::make('timing_offset_days')
                    ->label('Offset Hari dari Deadline')
                    ->helperText('Negatif = sebelum deadline. Contoh: -3 = H-3. Kosongkan untuk langsung kirim.')
                    ->integer()
                    ->nullable()
                    ->dehydrated(false)
                    ->afterStateHydrated(fn ($component, $record) =>
                        $component->state($record?->timing['offset_days'] ?? null)
                    ),

                TimePicker::make('timing_time')
                    ->label('Jam Pengiriman')
                    ->default('08:00')
                    ->nullable()
                    ->dehydrated(false)
                    ->afterStateHydrated(fn ($component, $record) =>
                        $component->state($record?->timing['time'] ?? '08:00')
                    ),
            ]),

            Section::make('Kondisi')->schema([
                Toggle::make('conditions_only_incomplete')
                    ->label('Hanya Unit yang Belum Lengkap Input')
                    ->dehydrated(false)
                    ->afterStateHydrated(fn ($component, $record) =>
                        $component->state($record?->conditions['only_incomplete'] ?? false)
                    ),
            ]),
        ]);
    }

    public static function buildJsonFields(array $data): array
    {
        $data['recipients'] = ['type' => $data['recipients_type']];
        if ($data['recipients_type'] === 'role') {
            $data['recipients']['roles'] = $data['recipients_roles'] ?? [];
        }

        $data['timing'] = null;
        if (filled($data['timing_offset_days'])) {
            $data['timing'] = [
                'offset_days' => (int) $data['timing_offset_days'],
                'time'        => $data['timing_time'] ?? '08:00',
            ];
        }

        $data['conditions'] = null;
        if (! empty($data['conditions_only_incomplete'])) {
            $data['conditions'] = ['only_incomplete' => true];
        }

        unset($data['recipients_type'], $data['recipients_roles'], $data['timing_offset_days'], $data['timing_time'], $data['conditions_only_incomplete']);

        return $data;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('template.name')->label('Template')->searchable(),
                TextColumn::make('template.event_type')->label('Event')->formatStateUsing(fn ($state) => $state->label()),
                TextColumn::make('recipients')->label('Penerima')->formatStateUsing(fn ($state) => match($state['type']) {
                    'pic'            => 'PIC Unit',
                    'all_unit_users' => 'Semua User',
                    'role'           => 'Role: ' . implode(', ', $state['roles'] ?? []),
                    default          => '-',
                }),
                TextColumn::make('timing')->label('Jadwal')->formatStateUsing(fn ($state) =>
                    $state ? "H{$state['offset_days']} jam {$state['time']}" : 'Langsung'
                ),
                IconColumn::make('is_active')->label('Aktif')->boolean(),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()->requiresConfirmation(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index'  => Pages\ListWaNotificationRules::route('/'),
            'create' => Pages\CreateWaNotificationRule::route('/create'),
            'edit'   => Pages\EditWaNotificationRule::route('/{record}/edit'),
        ];
    }
}
```

- [ ] **Buat Pages**

`app/Filament/Admin/Resources/WaNotificationRuleResource/Pages/ListWaNotificationRules.php`:
```php
<?php

namespace App\Filament\Admin\Resources\WaNotificationRuleResource\Pages;

use App\Filament\Admin\Resources\WaNotificationRuleResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListWaNotificationRules extends ListRecords
{
    protected static string $resource = WaNotificationRuleResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
```

`app/Filament/Admin/Resources/WaNotificationRuleResource/Pages/CreateWaNotificationRule.php`:
```php
<?php

namespace App\Filament\Admin\Resources\WaNotificationRuleResource\Pages;

use App\Filament\Admin\Resources\WaNotificationRuleResource;
use Filament\Resources\Pages\CreateRecord;

class CreateWaNotificationRule extends CreateRecord
{
    protected static string $resource = WaNotificationRuleResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return WaNotificationRuleResource::buildJsonFields($data);
    }
}
```

`app/Filament/Admin/Resources/WaNotificationRuleResource/Pages/EditWaNotificationRule.php`:
```php
<?php

namespace App\Filament\Admin\Resources\WaNotificationRuleResource\Pages;

use App\Filament\Admin\Resources\WaNotificationRuleResource;
use Filament\Resources\Pages\EditRecord;

class EditWaNotificationRule extends EditRecord
{
    protected static string $resource = WaNotificationRuleResource::class;

    protected function mutateFormDataBeforeSave(array $data): array
    {
        return WaNotificationRuleResource::buildJsonFields($data);
    }
}
```

> **Catatan:** Method `buildJsonFields` di Resource harus dijadikan `public static` agar bisa dipanggil dari Pages. Ubah visibility di Resource.

- [ ] **Verifikasi tidak ada PHP error**

```bash
php artisan route:list | grep wa-notification-rules
```

Expected: route `/admin/wa-notification-rules` muncul

- [ ] **Commit**

```bash
git add app/Filament/Admin/Resources/WaNotificationRuleResource.php app/Filament/Admin/Resources/WaNotificationRuleResource/
git commit -m "feat: add WaNotificationRuleResource for managing WA sending rules"
```

---

## Task 10: WaNotificationLog Page (Filament)

**Files:**
- Create: `app/Filament/Admin/Pages/WaNotificationLog.php`
- Create: `resources/views/filament/admin/pages/wa-notification-log.blade.php`

- [ ] **Buat WaNotificationLog.php**

```php
<?php

namespace App\Filament\Admin\Pages;

use App\Models\Unit;
use App\Models\WaSendLog;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class WaNotificationLog extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-clock';

    protected static ?string $navigationLabel = 'Riwayat Pengiriman';

    protected static \UnitEnum|string|null $navigationGroup = 'Notifikasi WA';

    protected static ?int $navigationSort = 3;

    protected static ?string $title = 'Riwayat Pengiriman WA';

    protected static ?string $slug = 'wa-notification-log';

    protected string $view = 'filament.admin.pages.wa-notification-log';

    public function table(Table $table): Table
    {
        return $table
            ->query(WaSendLog::query()->latest()->with(['unit', 'rule.template']))
            ->columns([
                TextColumn::make('created_at')->label('Waktu')->dateTime('d/m/Y H:i')->sortable(),
                TextColumn::make('unit.name')->label('Unit')->searchable(),
                TextColumn::make('rule.template.name')->label('Template')->default('-'),
                TextColumn::make('recipient_name')->label('Penerima')->searchable(),
                TextColumn::make('recipient_phone')->label('Nomor WA'),
                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->color(fn ($state) => match($state) {
                        'sent'    => 'success',
                        'failed'  => 'danger',
                        'pending' => 'warning',
                        default   => 'gray',
                    }),
                TextColumn::make('error_message')->label('Keterangan Error')->default('-')->wrap(),
                TextColumn::make('sent_at')->label('Terkirim')->dateTime('d/m/Y H:i')->default('-'),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->options(['pending' => 'Pending', 'sent' => 'Terkirim', 'failed' => 'Gagal']),
                SelectFilter::make('unit_id')
                    ->label('Unit')
                    ->options(Unit::pluck('name', 'id')),
            ])
            ->defaultSort('created_at', 'desc');
    }
}
```

- [ ] **Buat view**

```bash
mkdir -p resources/views/filament/admin/pages
```

`resources/views/filament/admin/pages/wa-notification-log.blade.php`:
```blade
<x-filament-panels::page>
    {{ $this->table }}
</x-filament-panels::page>
```

- [ ] **Verifikasi**

```bash
php artisan route:list | grep wa-notification-log
```

Expected: route `/admin/wa-notification-log` muncul

- [ ] **Commit**

```bash
git add app/Filament/Admin/Pages/WaNotificationLog.php resources/views/filament/admin/pages/wa-notification-log.blade.php
git commit -m "feat: add WaNotificationLog page for send history"
```

---

## Task 11: Manual Trigger di MonitoringPengisian

**Files:**
- Modify: `app/Filament/Admin/Pages/MonitoringPengisian.php`
- Modify: `app/Livewire/Admin/MonitoringPengisian.php` (jika logic ada di Livewire)

- [ ] **Baca isi MonitoringPengisian saat ini untuk pahami struktur**

```bash
cat app/Filament/Admin/Pages/MonitoringPengisian.php
cat app/Livewire/Admin/MonitoringPengisian.php 2>/dev/null || echo "No Livewire component"
cat resources/views/filament/admin/pages/monitoring-pengisian.blade.php 2>/dev/null | head -50
```

- [ ] **Tambah action manual trigger ke Livewire component atau Page**

Jika MonitoringPengisian menggunakan Livewire (`app/Livewire/Admin/MonitoringPengisian.php`), tambah method:

```php
use App\Enums\WaEventType;
use App\Models\Unit;
use App\Services\WaNotificationService;
use Filament\Notifications\Notification;

public function sendManualReminder(int $unitId): void
{
    $unit = Unit::with('picUser')->findOrFail($unitId);

    app(WaNotificationService::class)->dispatchForUnit(
        WaEventType::ManualReminder,
        $unit,
        [
            'unit_name'  => $unit->name,
            'pic_name'   => $unit->picUser?->name ?? '-',
            'month_year' => now()->translatedFormat('F Y'),
            'deadline'   => '', // isi jika context tersedia
        ]
    );

    Notification::make()
        ->title('Reminder WA dikirim untuk ' . $unit->name)
        ->success()
        ->send();
}
```

Jika MonitoringPengisian hanya Filament Page (tanpa Livewire), tambah `Action` di header:

```php
use Filament\Actions\Action;
use App\Enums\WaEventType;
use App\Models\Unit;
use App\Services\WaNotificationService;
use Filament\Forms\Components\Select;

protected function getHeaderActions(): array
{
    return [
        Action::make('sendReminder')
            ->label('Kirim Reminder WA')
            ->icon('heroicon-o-bell')
            ->form([
                Select::make('unit_id')
                    ->label('Unit')
                    ->options(Unit::where('is_active', true)->pluck('name', 'id'))
                    ->required(),
            ])
            ->action(function (array $data, WaNotificationService $service) {
                $unit = Unit::with('picUser')->findOrFail($data['unit_id']);
                $service->dispatchForUnit(WaEventType::ManualReminder, $unit, [
                    'unit_name'  => $unit->name,
                    'pic_name'   => $unit->picUser?->name ?? '-',
                    'month_year' => now()->translatedFormat('F Y'),
                ]);
            })
            ->successNotificationTitle('Reminder WA berhasil dikirim'),
    ];
}
```

- [ ] **Commit**

```bash
git add app/Filament/Admin/Pages/MonitoringPengisian.php app/Livewire/Admin/MonitoringPengisian.php
git commit -m "feat: add manual WA reminder trigger to MonitoringPengisian"
```

---

## Task 12: Full Test Suite + Final Verification

- [ ] **Jalankan seluruh test suite**

```bash
php artisan test
```

Expected: semua PASS, tidak ada regression

- [ ] **Jalankan tinker smoke test — pastikan service resolve OK**

```bash
php artisan tinker
```

```php
use App\Enums\WaEventType;
use App\Models\Unit;
use App\Services\WaNotificationService;

$unit = Unit::first();
$service = new WaNotificationService();
// Harusnya tidak error (meskipun skip karena token kosong di local)
$service->dispatchForUnit(WaEventType::ManualReminder, $unit, ['unit_name' => $unit->name]);
```

- [ ] **Cek navigation group "Notifikasi WA" muncul di admin panel**

Buka `http://localhost/admin` → login sebagai admin → pastikan sidebar ada group "Notifikasi WA" dengan 3 item.

- [ ] **Final commit jika ada perubahan**

```bash
git add -A
git commit -m "feat: WA Notification Center complete"
```
