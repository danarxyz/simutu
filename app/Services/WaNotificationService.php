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
use App\Services\Wa\WaCircuitBreaker;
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
        private readonly FonnteApiService $fonnte,
        private readonly WaCircuitBreaker $circuitBreaker,
    ) {}

    public function dispatchForUnit(
        WaEventType $event,
        Unit $unit,
        array $context,
        int $baseIndex = 0,
        ?int $triggeredByUserId = null,
        ?int $ruleId = null,
    ): void
    {
        // Pastikan URL selalu terisi — caller boleh override, tapi jangan sampai {{app_url}} terkirim literal
        $context = array_merge([
            'app_url' => $event->appUrl(),
            'admin_url' => $event->appUrl(),
        ], $context);

        if (empty(\App\Services\FonnteApiService::token())) {
            Log::warning('WaNotificationService: FONNTE_TOKEN not configured');

            return;
        }

        $rules = WaNotificationRule::query()
            ->where('is_active', true)
            ->when($ruleId, fn ($query) => $query->whereKey($ruleId))
            ->whereHas('template', fn ($q) => $q->where('event_type', $event->value)->where('is_active', true))
            ->with('template')
            ->get();

        $isTier1 = $this->isTier1($event);

        // Check system-level blocks and log once per rule
        if (! $this->quotaService->isAllowed($event)) {
            $quotaReason = $this->quotaService->blockReason($event);
            foreach ($rules as $rule) {
                $renderedMessage = $this->renderTemplate($rule->template->body, $context);
                $recipients = $this->resolveRecipients($rule, $unit);
                foreach ($recipients as $recipient) {
                    $phone = $recipient['user'] ? $this->normalizePhone($recipient['user']->phone_number ?? '') : null;
                    WaSendLog::create([
                        'wa_notification_rule_id' => $rule->id,
                        'unit_id' => $unit->id,
                        'triggered_by_user_id' => $triggeredByUserId,
                        'trigger_label' => $event->value,
                        'recipient_phone' => $phone,
                        'recipient_name' => $recipient['user']?->name,
                        'message_sent' => $renderedMessage,
                        'status' => 'skipped',
                        'error_message' => $quotaReason,
                    ]);
                }
            }

            return;
        }

        if ($this->isCircuitOpen() && ! $isTier1) {
            foreach ($rules as $rule) {
                $renderedMessage = $this->renderTemplate($rule->template->body, $context);
                $recipients = $this->resolveRecipients($rule, $unit);
                foreach ($recipients as $recipient) {
                    $phone = $recipient['user'] ? $this->normalizePhone($recipient['user']->phone_number ?? '') : null;
                    WaSendLog::create([
                        'wa_notification_rule_id' => $rule->id,
                        'unit_id' => $unit->id,
                        'triggered_by_user_id' => $triggeredByUserId,
                        'trigger_label' => $event->value,
                        'recipient_phone' => $phone,
                        'recipient_name' => $recipient['user']?->name,
                        'message_sent' => $renderedMessage,
                        'status' => 'skipped',
                        'error_message' => 'Pengiriman otomatis ditahan karena nomor pengirim bermasalah berulang. SIMUTU akan menunggu nomor siap kembali.',
                    ]);
                }
            }

            return;
        }

        // Collect all recipients per rule
        $allRecipientsByRule = [];
        foreach ($rules as $rule) {
            $allRecipientsByRule[$rule->id] = $this->resolveRecipients($rule, $unit);
        }

        // Batch validate all phone numbers at once
        $flatRecipients = collect($allRecipientsByRule)->flatten(1)->all();
        $unregistered = $this->batchValidate($flatRecipients);

        $dispatchIndex = $baseIndex;
        foreach ($rules as $rule) {
            foreach ($allRecipientsByRule[$rule->id] as $recipient) {
                $phone = $recipient['user'] ? $this->normalizePhone($recipient['user']->phone_number ?? '') : null;

                if ($phone && in_array($phone, $unregistered, true)) {
                    WaSendLog::create([
                        'wa_notification_rule_id' => $rule->id,
                        'unit_id' => $unit->id,
                        'triggered_by_user_id' => $triggeredByUserId,
                        'trigger_label' => $event->value,
                        'recipient_phone' => $phone,
                        'recipient_name' => $recipient['user']->name,
                        'message_sent' => null,
                        'status' => 'failed',
                        'error_message' => 'not_registered_wa',
                    ]);

                    continue;
                }

                $this->processRecipient($rule, $unit, $recipient, $context, $dispatchIndex, $triggeredByUserId);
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
        ?int $triggeredByUserId = null,
    ): ?WaSendLog {
        if (empty(\App\Services\FonnteApiService::token())) {
            Log::warning('WaNotificationService: FONNTE_TOKEN not configured');

            return null;
        }

        $normalizedPhone = $this->normalizePhone($phone);

        if (empty($normalizedPhone)) {
            return null;
        }

        $resolvedUser = User::whereNotNull('phone_number')
            ->get(['id', 'name', 'phone_number', 'wa_opt_out', 'wa_confirmed_at'])
            ->first(fn ($user) => $this->normalizePhone($user->phone_number) === $normalizedPhone);

        if ($resolvedUser?->wa_opt_out && ! $force) {
            WaSendLog::create([
                'wa_notification_rule_id' => null,
                'unit_id' => $unitId,
                'triggered_by_user_id' => $triggeredByUserId,
                'trigger_label' => $triggerLabel,
                'recipient_phone' => $normalizedPhone,
                'recipient_name' => $resolvedUser->name,
                'message_sent' => $message,
                'status' => 'skipped',
                'error_message' => 'wa_opt_out',
            ]);

            return null;
        }

        if ($resolvedUser && ! $resolvedUser->wa_confirmed_at && ! $force) {
            WaSendLog::create([
                'wa_notification_rule_id' => null,
                'unit_id' => $unitId,
                'triggered_by_user_id' => $triggeredByUserId,
                'trigger_label' => $triggerLabel,
                'recipient_phone' => $normalizedPhone,
                'recipient_name' => $resolvedUser->name,
                'message_sent' => $message,
                'status' => 'skipped',
                'error_message' => 'wa_not_confirmed',
            ]);

            return null;
        }

        if (! $force && ! $this->quotaService->isAllowed(WaEventType::ManualReminder)) {
            WaSendLog::create([
                'wa_notification_rule_id' => null,
                'unit_id' => $unitId,
                'triggered_by_user_id' => $triggeredByUserId,
                'trigger_label' => $triggerLabel,
                'recipient_phone' => $normalizedPhone,
                'recipient_name' => $resolvedUser?->name,
                'message_sent' => $message,
                'status' => 'skipped',
                'error_message' => $this->quotaService->blockReason(WaEventType::ManualReminder),
            ]);

            return null;
        }

        if (! $force && ! $this->quotaService->isRecipientAllowed($normalizedPhone)) {
            WaSendLog::create([
                'wa_notification_rule_id' => null,
                'unit_id' => $unitId,
                'triggered_by_user_id' => $triggeredByUserId,
                'trigger_label' => $triggerLabel,
                'recipient_phone' => $normalizedPhone,
                'recipient_name' => $resolvedUser?->name,
                'message_sent' => $message,
                'status' => 'skipped',
                'error_message' => $this->quotaService->recipientBlockReason($normalizedPhone),
            ]);

            return null;
        }

        if (! $force && Redis::exists("wa_cooldown:{$normalizedPhone}")) {
            WaSendLog::create([
                'wa_notification_rule_id' => null,
                'unit_id' => $unitId,
                'triggered_by_user_id' => $triggeredByUserId,
                'trigger_label' => $triggerLabel,
                'recipient_phone' => $normalizedPhone,
                'recipient_name' => $resolvedUser?->name,
                'message_sent' => $message,
                'status' => 'skipped',
                'error_message' => 'cooldown_active',
            ]);

            return null;
        }

        $log = WaSendLog::create([
            'wa_notification_rule_id' => null,
            'unit_id' => $unitId,
            'triggered_by_user_id' => $triggeredByUserId,
            'trigger_label' => $triggerLabel,
            'recipient_phone' => $normalizedPhone,
            'recipient_name' => $resolvedUser?->name,
            'message_sent' => $message,
            'status' => 'pending',
            'forced_send' => $force,
        ]);

        $cancelWindow = (int) Setting::get(SettingKey::WaCancelWindowSeconds);

        SendWaMessageJob::dispatch($log->id, $normalizedPhone, $message)
            ->delay(now()->addSeconds($cancelWindow + random_int(0, 30)));

        return $log;
    }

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
        ?int $triggeredByUserId = null,
    ): void {
        if ($recipient['error']) {
            WaSendLog::create([
                'wa_notification_rule_id' => $rule->id,
                'unit_id' => $unit->id,
                'triggered_by_user_id' => $triggeredByUserId,
                'trigger_label' => $rule->template->event_type->value,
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
                'triggered_by_user_id' => $triggeredByUserId,
                'trigger_label' => $rule->template->event_type->value,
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
                WaSendLog::create([
                    'wa_notification_rule_id' => $rule->id,
                    'unit_id' => $unit->id,
                    'triggered_by_user_id' => $triggeredByUserId,
                    'trigger_label' => $rule->template->event_type->value,
                    'recipient_phone' => $this->normalizePhone($user->phone_number),
                    'recipient_name' => $user->name,
                    'message_sent' => $this->renderTemplate($rule->template->body, $context),
                    'status' => 'skipped',
                    'error_message' => 'Kondisi only_incomplete: data '.$prevMonth->translatedFormat('F Y').' sudah lengkap (0 hari kosong) — pengingat tidak relevan, tidak dikirim.',
                ]);

                return;
            }
        }

        $phone = $this->normalizePhone($user->phone_number);

        $isTier1Event = $this->isTier1($rule->template->event_type);

        if (! $user->wa_confirmed_at) {
            WaSendLog::create([
                'wa_notification_rule_id' => $rule->id,
                'unit_id' => $unit->id,
                'triggered_by_user_id' => $triggeredByUserId,
                'trigger_label' => $rule->template->event_type->value,
                'recipient_phone' => $phone,
                'recipient_name' => $user->name,
                'message_sent' => $this->renderTemplate($rule->template->body, $context),
                'status' => 'skipped',
                'error_message' => 'wa_not_confirmed',
            ]);

            return;
        }

        if (! $isTier1Event && ! $this->quotaService->isRecipientAllowed($phone)) {
            WaSendLog::create([
                'wa_notification_rule_id' => $rule->id,
                'unit_id' => $unit->id,
                'triggered_by_user_id' => $triggeredByUserId,
                'trigger_label' => $rule->template->event_type->value,
                'recipient_phone' => $phone,
                'recipient_name' => $user->name,
                'message_sent' => $this->renderTemplate($rule->template->body, $context),
                'status' => 'skipped',
                'error_message' => $this->quotaService->recipientBlockReason($phone),
            ]);

            return;
        }

        if ($rule->template->event_type === WaEventType::RevisionRequestSubmitted) {
            $contextSlug = str_replace(' ', '-', strtolower($context['month_year'] ?? now()->format('Y-m')));
            $periodKey = $contextSlug.':'.$unit->id;
        } elseif ($isTier1Event) {
            $periodKey = now()->format('Y-m').':'.$unit->id;
        } else {
            $periodKey = now()->format('Y-m-d');
        }
        $idempotencyKey = "wa_sent:{$rule->id}:{$unit->id}:{$phone}:{$periodKey}";

        $renderedMessage = $this->renderTemplate($rule->template->body, $context);

        if ($this->hasRecentDispatchLog($rule, $unit, $phone, $periodKey)) {
            WaSendLog::create([
                'wa_notification_rule_id' => $rule->id,
                'unit_id' => $unit->id,
                'triggered_by_user_id' => $triggeredByUserId,
                'trigger_label' => $rule->template->event_type->value,
                'period_key' => $periodKey,
                'recipient_phone' => $phone,
                'recipient_name' => $user->name,
                'message_sent' => $renderedMessage,
                'status' => 'skipped',
                'error_message' => 'Idempotency: notifikasi terjadwal sudah memiliki log aktif untuk rule, unit, penerima, dan periode ini.',
            ]);

            return;
        }

        if (Redis::exists($idempotencyKey)) {
            WaSendLog::create([
                'wa_notification_rule_id' => $rule->id,
                'unit_id' => $unit->id,
                'triggered_by_user_id' => $triggeredByUserId,
                'trigger_label' => $rule->template->event_type->value,
                'period_key' => $periodKey,
                'recipient_phone' => $phone,
                'recipient_name' => $user->name,
                'message_sent' => $renderedMessage,
                'status' => 'skipped',
                'error_message' => 'Idempotency: notifikasi "'.$rule->template->event_type->label().'" untuk periode "'.(($context['month_year'] ?? $context['periode'] ?? now()->translatedFormat('F Y'))).'" sudah pernah dikirim ke nomor ini '.($isTier1Event ? 'bulan ini' : 'hari ini').'. Key: '.$idempotencyKey,
            ]);

            return;
        }

        if (! $isTier1Event && Redis::exists("wa_cooldown:{$phone}")) {
            WaSendLog::create([
                'wa_notification_rule_id' => $rule->id,
                'unit_id' => $unit->id,
                'triggered_by_user_id' => $triggeredByUserId,
                'trigger_label' => $rule->template->event_type->value,
                'period_key' => $periodKey,
                'recipient_phone' => $phone,
                'recipient_name' => $user->name,
                'message_sent' => $renderedMessage,
                'status' => 'skipped',
                'error_message' => 'Cooldown aktif: nomor '.$phone.' baru saja menerima WA dari event lain. Key: wa_cooldown:'.$phone,
            ]);

            return;
        }

        Redis::setex($idempotencyKey, 86400, '1');

        $log = WaSendLog::create([
            'wa_notification_rule_id' => $rule->id,
            'unit_id' => $unit->id,
            'triggered_by_user_id' => $triggeredByUserId,
            'trigger_label' => $rule->template->event_type->value,
            'period_key' => $periodKey,
            'recipient_phone' => $phone,
            'recipient_name' => $user->name,
            'message_sent' => $renderedMessage,
            'status' => 'pending',
        ]);

        $cancelWindow = (int) Setting::get(SettingKey::WaCancelWindowSeconds);
        $staggerBase = $isTier1Event ? 0 : $index * (int) Setting::get(SettingKey::WaStaggerSeconds);
        $jitter = $isTier1Event ? 0 : random_int(0, 30);

        SendWaMessageJob::dispatch($log->id, $phone, $renderedMessage)
            ->allowWhenCircuitOpen($isTier1Event)
            ->delay(now()->addSeconds($cancelWindow + $staggerBase + $jitter));
    }

    private function hasRecentDispatchLog(WaNotificationRule $rule, Unit $unit, string $phone, string $periodKey): bool
    {
        return WaSendLog::query()
            ->where('wa_notification_rule_id', $rule->id)
            ->where('unit_id', $unit->id)
            ->where('recipient_phone', $phone)
            ->where('trigger_label', $rule->template->event_type->value)
            ->where('period_key', $periodKey)
            ->whereIn('status', ['pending', 'sending', 'queued', 'sent', 'held'])
            ->exists();
    }

    private function renderTemplate(string $body, array $context): string
    {
        foreach ($context as $key => $value) {
            $body = str_replace('{{'.$key.'}}', (string) ($value ?? ''), $body);
        }

        // Jangan kirim placeholder literal ke penerima
        $body = preg_replace('/\{\{[^}]+\}\}/', '', $body);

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
        return $this->circuitBreaker->isOpen();
    }
}
