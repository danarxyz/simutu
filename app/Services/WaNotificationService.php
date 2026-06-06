<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\SettingKey;
use App\Enums\WaEventType;
use App\Jobs\SendWaMessageJob;
use App\Models\Setting;
use App\Models\Unit;
use App\Models\User;
use App\Models\WaNotificationRule;
use App\Models\WaSendLog;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Redis;

class WaNotificationService
{
    private const TIER_1_EVENTS = [
        WaEventType::RevisionRequestSubmitted,
        WaEventType::SubmissionLocked,
    ];

    public function __construct(
        private readonly LaporanService $laporanService,
        private readonly WaQuotaService $quotaService,
    ) {}

    public function dispatchForUnit(WaEventType $event, Unit $unit, array $context, int $baseIndex = 0): void
    {
        if (empty(config('services.fonnte.token'))) {
            Log::warning('WaNotificationService: FONNTE_TOKEN not configured');

            return;
        }

        if (! $this->quotaService->isAllowed($event)) {
            Log::info("WA quota exceeded — skipping event: {$event->value}");

            return;
        }

        if ($this->isCircuitOpen() && ! $this->isTier1($event)) {
            Log::info("WA circuit breaker open — skipping tier-2 event: {$event->value}");

            return;
        }

        $rules = WaNotificationRule::query()
            ->where('is_active', true)
            ->whereHas('template', fn ($q) => $q->where('event_type', $event->value)->where('is_active', true))
            ->with('template')
            ->get();

        $dispatchIndex = $baseIndex;
        foreach ($rules as $rule) {
            $recipients = $this->resolveRecipients($rule, $unit);

            foreach ($recipients as $recipient) {
                $this->processRecipient($rule, $unit, $recipient, $context, $dispatchIndex);
                $dispatchIndex++;
            }
        }
    }

    public function dispatchDirect(
        string $phone,
        string $message,
        ?int $unitId,
        string $triggerLabel,
        bool $force = false,
    ): ?WaSendLog {
        if (empty(config('services.fonnte.token'))) {
            Log::warning('WaNotificationService: FONNTE_TOKEN not configured');

            return null;
        }

        $normalizedPhone = $this->normalizePhone($phone);

        if (empty($normalizedPhone)) {
            return null;
        }

        $log = WaSendLog::create([
            'wa_notification_rule_id' => null,
            'unit_id' => $unitId,
            'recipient_phone' => $normalizedPhone,
            'recipient_name' => null,
            'message_sent' => $message,
            'status' => 'pending',
            'forced_send' => $force,
        ]);

        SendWaMessageJob::dispatch($log->id, $normalizedPhone, $message);

        return $log;
    }

    private function resolveRecipients(WaNotificationRule $rule, Unit $unit): array
    {
        $type = $rule->recipients['type'] ?? 'pic';

        return match ($type) {
            'pic' => $this->resolvePicRecipient($unit),
            'all_unit_users' => $this->resolveAllUnitUsers($unit),
            'role' => $this->resolveByRole($unit, $rule->recipients['roles'] ?? []),
            'admin_role' => $this->resolveAdminUsers($rule->recipients['roles'] ?? ['admin']),
            default => [],
        };
    }

    private function resolvePicRecipient(Unit $unit): array
    {
        if (! $unit->pic_user_id) {
            return [['user' => null, 'error' => 'no_pic']];
        }

        $unit->loadMissing('picUser');
        $pic = $unit->picUser;

        if ($pic?->wa_opt_out) {
            return [];
        }

        return [['user' => $pic, 'error' => null]];
    }

    private function resolveAllUnitUsers(Unit $unit): array
    {
        $unit->loadMissing('users');

        return $unit->users
            ->reject(fn ($u) => $u->wa_opt_out)
            ->map(fn ($u) => ['user' => $u, 'error' => null])
            ->toArray();
    }

    private function resolveByRole(Unit $unit, array $roles): array
    {
        $unit->loadMissing('users');

        return $unit->users
            ->filter(fn ($u) => $u->hasAnyRole($roles) && ! $u->wa_opt_out)
            ->map(fn ($u) => ['user' => $u, 'error' => null])
            ->values()
            ->toArray();
    }

    private function resolveAdminUsers(array $roles): array
    {
        return User::role($roles)->where('wa_opt_out', false)->get()
            ->map(fn ($u) => ['user' => $u, 'error' => null])
            ->toArray();
    }

    private function processRecipient(
        WaNotificationRule $rule,
        Unit $unit,
        array $recipient,
        array $context,
        int $index = 0,
    ): void {
        if ($recipient['error']) {
            WaSendLog::create([
                'wa_notification_rule_id' => $rule->id,
                'unit_id' => $unit->id,
                'recipient_phone' => null,
                'recipient_name' => null,
                'message_sent' => null,
                'status' => 'failed',
                'error_message' => $recipient['error'],
            ]);

            return;
        }

        $user = $recipient['user'];

        if (empty($user->phone_number)) {
            WaSendLog::create([
                'wa_notification_rule_id' => $rule->id,
                'unit_id' => $unit->id,
                'recipient_phone' => null,
                'recipient_name' => $user->name,
                'message_sent' => null,
                'status' => 'failed',
                'error_message' => 'no_phone_number',
            ]);

            return;
        }

        if ($rule->conditions['only_incomplete'] ?? false) {
            $prevMonth = now()->subMonth();
            $incomplete = $this->laporanService->getIncompleteDaysCount(
                $unit,
                $prevMonth->year,
                $prevMonth->month,
            );
            if ($incomplete === 0) {
                return;
            }
        }

        $phone = $this->normalizePhone($user->phone_number);

        $isTier1Event = $this->isTier1($rule->template->event_type);

        $periodKey = $isTier1Event
            ? now()->format('Y-m').':'.$unit->id
            : now()->format('Y-m-d');
        $idempotencyKey = "wa_sent:{$rule->id}:{$unit->id}:{$phone}:{$periodKey}";

        if (Redis::exists($idempotencyKey)) {
            return;
        }

        if (! $isTier1Event && Redis::exists("wa_cooldown:{$phone}")) {
            Log::info("WA skipped (cooldown): {$phone}");

            return;
        }

        Redis::setex($idempotencyKey, 86400, '1');

        $message = $this->renderTemplate($rule->template->body, $context);

        $log = WaSendLog::create([
            'wa_notification_rule_id' => $rule->id,
            'unit_id' => $unit->id,
            'recipient_phone' => $phone,
            'recipient_name' => $user->name,
            'message_sent' => $message,
            'status' => 'pending',
        ]);

        $delay = $isTier1Event ? 0 : $index * (int) Setting::get(SettingKey::WaStaggerSeconds);

        $job = SendWaMessageJob::dispatch($log->id, $phone, $message);

        if ($delay > 0) {
            $job->delay(now()->addSeconds($delay));
        }
    }

    private function renderTemplate(string $body, array $context): string
    {
        foreach ($context as $key => $value) {
            $body = str_replace('{{'.$key.'}}', $value ?? '', $body);
        }

        return $body;
    }

    public function normalizePhone(string $phone): string
    {
        $phone = preg_replace('/\D/', '', $phone);

        if (str_starts_with($phone, '0')) {
            $phone = '62'.substr($phone, 1);
        }

        return $phone;
    }

    private function isTier1(WaEventType $event): bool
    {
        return in_array($event, self::TIER_1_EVENTS, strict: true);
    }

    private function isCircuitOpen(): bool
    {
        return (bool) Redis::exists('wa_circuit_open');
    }
}
