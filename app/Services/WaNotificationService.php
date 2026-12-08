<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\SettingKey;
use App\Enums\WaEventType;
use App\Jobs\SendPushNotificationJob;
use App\Jobs\SendWaMessageJob;
use App\Models\Setting;
use App\Models\Unit;
use App\Models\User;
use App\Models\WaNotificationRule;
use App\Models\WaSendLog;
use App\Models\WaTemplate;
use App\Services\Wa\WaCircuitBreaker;
use App\Services\Wa\WaFailureGuidanceService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Redis;
use Throwable;

class WaNotificationService
{
    private const TIER_1_EVENTS = [
        WaEventType::RevisionRequestSubmitted,
        WaEventType::SubmissionLocked,
    ];

    public function __construct(
        private readonly LaporanService $laporanService,
        private readonly WaQuotaService $quotaService,
        private readonly WaCircuitBreaker $circuitBreaker,
        private readonly WaFailureGuidanceService $guidance,
    ) {}

    /**
     * Cek cepat (tanpa efek samping) apakah event ini akan langsung diproses ke antrian pengiriman
     * atau kemungkinan tertahan (circuit breaker) / dilewati (kuota, token belum diset).
     * Dipakai untuk menyusun pesan konfirmasi yang jujur ke pengguna, bukan gerbang pengiriman
     * sesungguhnya — dispatchForUnit() tetap sumber kebenaran untuk keputusan kirim/tahan/lewati.
     */
    public function willDeliverImmediately(WaEventType $event): bool
    {
        if (! $this->isProviderConfigured()) {
            return false;
        }

        if (! $this->quotaService->isAllowed($event)) {
            return false;
        }

        if ($this->isCircuitOpen() && ! $this->isTier1($event)) {
            return false;
        }

        return true;
    }

    /**
     * @return WaSendLog[] semua log yang dibuat untuk pemanggilan ini — dipakai caller
     *                     (mis. reminder massal) untuk melaporkan hasil sebenarnya, bukan
     *                     asumsi "berhasil" begitu event di-dispatch.
     */
    public function dispatchForUnit(
        WaEventType $event,
        Unit $unit,
        array $context,
        int $baseIndex = 0,
        ?int $triggeredByUserId = null,
        ?int $ruleId = null,
    ): array {
        // Pastikan URL selalu terisi — caller boleh override, tapi jangan sampai {{app_url}} terkirim literal
        $context = array_merge([
            'app_url' => $event->appUrl(),
            'admin_url' => $event->appUrl(),
        ], $context);

        $rules = WaNotificationRule::query()
            ->where('is_active', true)
            ->when($ruleId, fn ($query) => $query->whereKey($ruleId))
            ->whereHas('template', fn ($q) => $q->where('event_type', $event->value)->where('is_active', true))
            ->with('template')
            ->get();

        // Dikirim lebih dulu dan tanpa syarat: notifikasi aplikasi tidak memakai
        // KaiwaAI, jadi justru saat WhatsApp mati, kehabisan kuota, atau tertahan
        // circuit breaker, jalur inilah yang masih memberi tahu penggunanya.
        $this->mirrorToPush($event, $rules, $unit, $context);

        if (! $this->isProviderConfigured()) {
            Log::warning('WaNotificationService: KaiwaAI API key / device id not configured');

            return [];
        }

        $isTier1 = $this->isTier1($event);

        $periodKey = $this->buildPeriodKey($event, $unit, $context, $isTier1);
        $created = [];

        // Check system-level blocks and log once per rule
        if (! $this->quotaService->isAllowed($event)) {
            $quotaReason = $this->quotaService->blockReason($event);
            foreach ($rules as $rule) {
                $renderedMessage = $this->renderTemplate($rule->template->body, $context);
                $recipients = $this->resolveRecipients($rule, $unit);
                foreach ($recipients as $recipient) {
                    $phone = $recipient['user'] ? $this->normalizePhone($recipient['user']->phone_number ?? '') : null;
                    $created[] = WaSendLog::create([
                        'wa_notification_rule_id' => $rule->id,
                        'unit_id' => $unit->id,
                        'triggered_by_user_id' => $triggeredByUserId,
                        'trigger_label' => $event->value,
                        'period_key' => $periodKey,
                        'recipient_phone' => $phone,
                        'recipient_name' => $recipient['user']?->name,
                        'message_sent' => $renderedMessage,
                        'status' => 'skipped',
                        'error_message' => $quotaReason,
                    ]);
                }
            }

            return $created;
        }

        if ($this->isCircuitOpen() && ! $isTier1) {
            foreach ($rules as $rule) {
                $renderedMessage = $this->renderTemplate($rule->template->body, $context);
                $recipients = $this->resolveRecipients($rule, $unit);
                foreach ($recipients as $recipient) {
                    $phone = $recipient['user'] ? $this->normalizePhone($recipient['user']->phone_number ?? '') : null;
                    $canHold = filled($phone);

                    $created[] = WaSendLog::create([
                        'wa_notification_rule_id' => $rule->id,
                        'unit_id' => $unit->id,
                        'triggered_by_user_id' => $triggeredByUserId,
                        'trigger_label' => $event->value,
                        'period_key' => $periodKey,
                        'recipient_phone' => $phone,
                        'recipient_name' => $recipient['user']?->name,
                        'message_sent' => $renderedMessage,
                        'status' => $canHold ? 'held' : 'skipped',
                        'error_message' => $canHold
                            ? 'Pengiriman otomatis ditahan karena nomor pengirim bermasalah berulang. SIMUTU akan menunggu nomor siap kembali.'
                            : ($recipient['error'] ?? 'no_recipient'),
                    ]);

                    if ($canHold) {
                        $this->circuitBreaker->incrementHeld();
                    }
                }
            }

            return $created;
        }

        // KaiwaAI tidak punya endpoint validasi nomor, jadi nomor yang tidak terdaftar
        // baru ketahuan lewat webhook message.failed setelah pesan diantrikan.
        $dispatchIndex = $baseIndex;
        foreach ($rules as $rule) {
            foreach ($this->resolveRecipients($rule, $unit) as $recipient) {
                $log = $this->processRecipient($rule, $unit, $recipient, $context, $dispatchIndex, $triggeredByUserId);
                if ($log) {
                    $created[] = $log;
                }
                $dispatchIndex++;
            }
        }

        return $created;
    }

    /**
     * Dispatch untuk event level rumah sakit (laporan INM/IMP-RS), yang penerimanya
     * ditentukan oleh role (mis. manajemen), bukan PIC satu unit tertentu — jadi tidak
     * memakai dispatchForUnit() yang mengharuskan sebuah Unit sebagai konteks.
     *
     * @return WaSendLog[]
     */
    public function dispatchToRoles(WaEventType $event, array $roles, array $context, ?int $triggeredByUserId = null): array
    {
        $context = array_merge([
            'app_url' => $event->appUrl(),
            'admin_url' => $event->appUrl(),
        ], $context);

        // Template yang dimatikan admin berarti event ini sengaja dibungkam, di kanal
        // mana pun, jadi pengecekannya harus mendahului notifikasi aplikasi.
        $template = WaTemplate::where('event_type', $event->value)->where('is_active', true)->first();
        if (! $template) {
            return [];
        }

        // Sama seperti dispatchForUnit(): notifikasi aplikasi lebih dulu dan tanpa
        // syarat KaiwaAI. Penerimanya role yang sama, tapi wa_opt_out diabaikan
        // karena hanya menolak WhatsApp.
        $this->queuePush(
            $event,
            User::role($roles)->pluck('id')->all(),
            $context,
            'roles:'.implode(',', $roles),
        );

        if (! $this->isProviderConfigured()) {
            Log::warning('WaNotificationService: KaiwaAI API key / device id not configured');

            return [];
        }

        $renderedMessage = $this->renderTemplate($template->body, $context);
        $periodKey = ($context['periode'] ?? now()->format('Y-m'));
        $created = [];

        foreach (User::role($roles)->where('wa_opt_out', false)->get() as $user) {
            if (empty($user->phone_number) || ! $user->wa_confirmed_at) {
                $created[] = WaSendLog::create([
                    'trigger_label' => $event->value,
                    'triggered_by_user_id' => $triggeredByUserId,
                    'recipient_phone' => $this->normalizePhone($user->phone_number ?? ''),
                    'recipient_name' => $user->name,
                    'message_sent' => $renderedMessage,
                    'status' => 'skipped',
                    'error_message' => empty($user->phone_number) ? 'no_phone_number' : 'wa_not_confirmed',
                ]);

                continue;
            }

            $phone = $this->normalizePhone($user->phone_number);
            $idempotencyKey = "wa_sent:{$event->value}:{$phone}:{$periodKey}";

            // Satu operasi atomik. Pola exists() lalu setex() memberi dua worker
            // celah untuk sama-sama lolos dan mengantrekan pesan duplikat.
            if (! Redis::set($idempotencyKey, '1', 'EX', 86400, 'NX')) {
                continue;
            }

            $log = null;

            try {
                $log = WaSendLog::create([
                    'trigger_label' => $event->value,
                    'triggered_by_user_id' => $triggeredByUserId,
                    'period_key' => $periodKey,
                    'recipient_phone' => $phone,
                    'recipient_name' => $user->name,
                    'message_sent' => $renderedMessage,
                    'status' => 'pending',
                    'scheduled_at' => now(),
                ]);

                $this->dispatchWaJob($log, $phone, $renderedMessage, allowWhenCircuitOpen: true);
            } catch (Throwable $exception) {
                $this->releaseFailedReservation($idempotencyKey, $log);

                throw $exception;
            }

            $created[] = $log;
        }

        return $created;
    }

    public function dispatchDirect(
        string $phone,
        string $message,
        ?int $unitId,
        string $triggerLabel,
        bool $force = false,
        ?int $triggeredByUserId = null,
    ): ?WaSendLog {
        if (! $this->isProviderConfigured()) {
            Log::warning('WaNotificationService: KaiwaAI API key / device id not configured');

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
            return WaSendLog::create([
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
        }

        if ($resolvedUser && ! $resolvedUser->wa_confirmed_at && ! $force) {
            return WaSendLog::create([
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
        }

        if (! $force && ! $this->quotaService->isAllowed(WaEventType::ManualReminder)) {
            return WaSendLog::create([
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
        }

        if (! $force && ! $this->quotaService->isRecipientAllowed($normalizedPhone)) {
            return WaSendLog::create([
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
        }

        if (! $force && Redis::exists("wa_cooldown:{$normalizedPhone}")) {
            return WaSendLog::create([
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
        }

        $cancelWindow = (int) Setting::get(SettingKey::WaCancelWindowSeconds);
        $delaySeconds = $cancelWindow + random_int(0, 30);
        $scheduledAt = now()->addSeconds($delaySeconds);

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
            'scheduled_at' => $scheduledAt,
        ]);

        SendWaMessageJob::dispatch($log->id, $normalizedPhone, $message)
            ->delay($scheduledAt);

        return $log;
    }

    /**
     * Terjemahkan hasil dispatchDirect()/processRecipient() jadi teks toast yang jujur
     * ke status pengiriman sebenarnya, bukan cuma "berhasil dimasukkan ke antrian".
     *
     * @return array{color: string, title: string}
     */
    public function describeOutcome(?WaSendLog $log): array
    {
        if (! $log) {
            return [
                'color' => 'danger',
                'title' => 'Gagal mengirim WA: token belum diatur atau nomor tidak valid.',
            ];
        }

        if (in_array($log->status, ['pending', 'sent', 'queued'], true)) {
            $recipient = $log->recipient_name ?? 'penerima';
            $eta = $this->formatEta($log->scheduled_at);

            return [
                'color' => 'success',
                'title' => "WA akan dikirim ke {$recipient}{$eta}.",
            ];
        }

        $guidance = $this->guidance->guidance($log->error_message, $log);

        return [
            'color' => $guidance['severity'],
            'title' => $guidance['message'],
        ];
    }

    /**
     * Ringkasan jujur untuk pengiriman batch (mis. reminder ke banyak unit sekaligus) —
     * dipakai supaya toast tidak bilang "dikirim ke semua unit" saat sebagian dilewati.
     *
     * @param  WaSendLog[]  $logs
     * @return array{color: string, title: string}
     */
    public function describeBatchOutcome(array $logs): array
    {
        if ($logs === []) {
            return ['color' => 'warning', 'title' => 'Tidak ada penerima yang memenuhi syarat untuk dikirimi WA.'];
        }

        $queued = 0;
        $skippedReasons = [];

        foreach ($logs as $log) {
            if (in_array($log->status, ['pending', 'sent', 'queued'], true)) {
                $queued++;

                continue;
            }

            $message = $this->guidance->guidance($log->error_message, $log)['message'];
            $skippedReasons[$message] = ($skippedReasons[$message] ?? 0) + 1;
        }

        $parts = [];
        if ($queued > 0) {
            $lastScheduledAt = collect($logs)
                ->filter(fn ($log) => in_array($log->status, ['pending', 'sent', 'queued'], true))
                ->max('scheduled_at');
            $eta = $this->formatEta($lastScheduledAt);
            $parts[] = "{$queued} penerima diantrikan".($eta !== '' ? " (selesai{$eta})" : '');
        }
        foreach ($skippedReasons as $reason => $count) {
            $parts[] = "{$count} penerima dilewati ({$reason})";
        }

        return [
            'color' => $queued > 0 && $skippedReasons === [] ? 'success' : ($queued > 0 ? 'warning' : 'danger'),
            'title' => 'Reminder WA: '.implode(', ', $parts).'.',
        ];
    }

    private function formatEta(?Carbon $scheduledAt): string
    {
        if (! $scheduledAt) {
            return '';
        }

        $seconds = (int) now()->diffInSeconds($scheduledAt, false);
        if ($seconds <= 0) {
            return '';
        }

        if ($seconds < 60) {
            return " dalam ~{$seconds} detik";
        }

        $minutes = (int) ceil($seconds / 60);

        return " dalam ~{$minutes} menit";
    }

    private function isProviderConfigured(): bool
    {
        return filled(KaiwaApiService::apiKey()) && filled(KaiwaApiService::deviceId());
    }

    /**
     * @param  bool  $ignoreOptOut  dipakai cermin notifikasi aplikasi: wa_opt_out hanya
     *                              menyatakan penolakan pesan WhatsApp, bukan penolakan
     *                              notifikasi di dalam aplikasi.
     */
    private function resolveRecipients(WaNotificationRule $rule, Unit $unit, bool $ignoreOptOut = false): array
    {
        $type = $rule->recipients['type'] ?? 'pic';

        return match ($type) {
            'pic' => $this->resolvePicRecipient($unit, $ignoreOptOut),
            'atasan_unit' => $this->resolveAtasanUnit($unit, $ignoreOptOut),
            'all_unit_users' => $this->resolveAllUnitUsers($unit, $ignoreOptOut),
            'role' => $this->resolveByRole($unit, $rule->recipients['roles'] ?? [], $ignoreOptOut),
            'admin_role' => $this->resolveAdminUsers($rule->recipients['roles'] ?? ['admin'], $ignoreOptOut),
            default => [],
        };
    }

    private function resolvePicRecipient(Unit $unit, bool $ignoreOptOut = false): array
    {
        if (! $unit->pic_user_id) {
            return [['user' => null, 'error' => 'no_pic']];
        }

        $unit->loadMissing('picUser');
        $pic = $unit->picUser;

        if ($pic?->wa_opt_out && ! $ignoreOptOut) {
            return [];
        }

        return [['user' => $pic, 'error' => null]];
    }

    private function resolveAtasanUnit(Unit $unit, bool $ignoreOptOut = false): array
    {
        if (! $unit->atasan_user_id) {
            return [['user' => null, 'error' => 'no_atasan']];
        }

        $unit->loadMissing('atasanUser');
        $atasan = $unit->atasanUser;

        if ($atasan?->wa_opt_out && ! $ignoreOptOut) {
            return [];
        }

        return [['user' => $atasan, 'error' => null]];
    }

    private function resolveAllUnitUsers(Unit $unit, bool $ignoreOptOut = false): array
    {
        $unit->loadMissing('users');

        return $unit->users
            ->reject(fn ($u) => $u->wa_opt_out && ! $ignoreOptOut)
            ->map(fn ($u) => ['user' => $u, 'error' => null])
            ->toArray();
    }

    private function resolveByRole(Unit $unit, array $roles, bool $ignoreOptOut = false): array
    {
        $unit->loadMissing('users');

        return $unit->users
            ->filter(fn ($u) => $u->hasAnyRole($roles) && (! $u->wa_opt_out || $ignoreOptOut))
            ->map(fn ($u) => ['user' => $u, 'error' => null])
            ->values()
            ->toArray();
    }

    private function resolveAdminUsers(array $roles, bool $ignoreOptOut = false): array
    {
        return User::role($roles)
            ->unless($ignoreOptOut, fn ($q) => $q->where('wa_opt_out', false))
            ->get()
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
    ): ?WaSendLog {
        if ($recipient['error']) {
            return WaSendLog::create([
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
        }

        $user = $recipient['user'];

        if (empty($user->phone_number)) {
            return WaSendLog::create([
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
        }

        if ($rule->conditions['only_incomplete'] ?? false) {
            $prevMonth = now()->subMonth();
            $incomplete = $this->laporanService->getIncompleteDaysCount(
                $unit,
                $prevMonth->year,
                $prevMonth->month,
            );
            if ($incomplete === 0) {
                return WaSendLog::create([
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
            }
        }

        $phone = $this->normalizePhone($user->phone_number);

        $isTier1Event = $this->isTier1($rule->template->event_type);

        if (! $user->wa_confirmed_at) {
            return WaSendLog::create([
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
        }

        if (! $isTier1Event && ! $this->quotaService->isRecipientAllowed($phone)) {
            return WaSendLog::create([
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
        }

        $periodKey = $this->buildPeriodKey($rule->template->event_type, $unit, $context, $isTier1Event);
        $idempotencyKey = "wa_sent:{$rule->id}:{$unit->id}:{$phone}:{$periodKey}";

        $renderedMessage = $this->renderTemplate($rule->template->body, $context);

        if ($this->hasRecentDispatchLog($rule, $unit, $phone, $periodKey)) {
            return WaSendLog::create([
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
        }

        if (! $isTier1Event && Redis::exists("wa_cooldown:{$phone}")) {
            return WaSendLog::create([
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
        }

        // Reservasi atomik setelah lolos cooldown. SET NX mencegah dua worker
        // simultan sama-sama membuat log pending dan mengantrekan pesan yang sama.
        if (! Redis::set($idempotencyKey, '1', 'EX', 86400, 'NX')) {
            return WaSendLog::create([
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
        }

        $cancelWindow = (int) Setting::get(SettingKey::WaCancelWindowSeconds);
        $staggerBase = $isTier1Event ? 0 : $index * (int) Setting::get(SettingKey::WaStaggerSeconds);
        $jitter = $isTier1Event ? 0 : random_int(0, 30);
        $scheduledAt = now()->addSeconds($cancelWindow + $staggerBase + $jitter);

        $log = null;

        try {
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
                'scheduled_at' => $scheduledAt,
            ]);

            $this->dispatchWaJob(
                $log,
                $phone,
                $renderedMessage,
                allowWhenCircuitOpen: $isTier1Event,
                delay: $scheduledAt,
            );
        } catch (Throwable $exception) {
            $this->releaseFailedReservation($idempotencyKey, $log);

            throw $exception;
        }

        return $log;
    }

    /**
     * Dipisahkan agar kegagalan broker dapat diuji tanpa menghubungi provider.
     */
    protected function dispatchWaJob(
        WaSendLog $log,
        string $phone,
        string $message,
        bool $allowWhenCircuitOpen,
        ?Carbon $delay = null,
    ): void {
        $pendingDispatch = SendWaMessageJob::dispatch($log->id, $phone, $message)
            ->allowWhenCircuitOpen($allowWhenCircuitOpen);

        if ($delay !== null) {
            $pendingDispatch->delay($delay);
        }
    }

    /**
     * Klaim NX hanya sah jika log berhasil disimpan dan job berhasil diserahkan
     * ke broker. Kegagalan terkontrol harus membuka retry dan meninggalkan jejak
     * audit yang tidak dianggap sebagai dispatch aktif.
     */
    private function releaseFailedReservation(string $idempotencyKey, ?WaSendLog $log): void
    {
        if ($log?->status === 'pending') {
            $log->update([
                'status' => 'failed',
                'error_message' => 'queue_dispatch_failed',
            ]);
        }

        // Fail-closed: reservasi baru boleh dibuka setelah jejak DB tidak lagi
        // dianggap dispatch aktif. Bila update DB gagal, exception menghentikan
        // alur di sini dan key tetap hidup sehingga retry tidak membuat duplikat.
        Redis::del($idempotencyKey);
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
        return KaiwaApiService::normalizeE164($phone);
    }

    private function isTier1(WaEventType $event): bool
    {
        return in_array($event, self::TIER_1_EVENTS, strict: true);
    }

    /**
     * Kunci korelasi periode, dipakai untuk idempotency DAN supaya pemanggil (mis. InputHarian)
     * bisa mencari WaSendLog milik pengajuan tertentu terlepas dari status akhirnya
     * (terkirim, tertahan, atau dilewati).
     */
    /**
     * Cermin ke notifikasi aplikasi.
     *
     * Berjalan berdampingan dengan WhatsApp, bukan menggantikannya: push gratis dan
     * cepat tapi tidak punya bukti terkirim, WhatsApp berbiaya dan berkuota tapi
     * pasti sampai. Karena itu cermin ini sengaja tidak memakai kuota, circuit
     * breaker, maupun WaSendLog, dan tidak pernah menggagalkan pengiriman WA.
     *
     * Kuncinya: penerima diambil dari aturan WA yang sama, jadi tidak ada daftar
     * penerima kedua yang bisa melenceng. Yang berbeda hanya wa_opt_out, yang
     * menolak pesan WhatsApp saja, dan nomor telepon yang memang tidak relevan.
     *
     * @param  iterable<int, WaNotificationRule>  $rules
     * @param  array<string, mixed>  $context
     */
    private function mirrorToPush(WaEventType $event, iterable $rules, Unit $unit, array $context): void
    {
        if (! Setting::get(SettingKey::PushMirrorWa)) {
            return;
        }

        $userIds = [];

        foreach ($rules as $rule) {
            // only_incomplete bukan syarat kanal, melainkan syarat relevansi: kalau
            // datanya sudah lengkap, pengingatnya memang tidak perlu ada, di kanal
            // mana pun. Gerbang WhatsApp lain (kuota, cooldown, nomor belum
            // dikonfirmasi) sengaja tidak diikuti karena hanya soal kanal.
            if (($rule->conditions['only_incomplete'] ?? false) && $this->isUnitComplete($unit)) {
                continue;
            }

            foreach ($this->resolveRecipients($rule, $unit, ignoreOptOut: true) as $recipient) {
                if ($recipient['user']) {
                    $userIds[] = $recipient['user']->id;
                }
            }
        }

        $this->queuePush($event, array_values(array_unique($userIds)), $context, (string) $unit->id);
    }

    private function isUnitComplete(Unit $unit): bool
    {
        $prevMonth = now()->subMonth();

        return $this->laporanService->getIncompleteDaysCount($unit, $prevMonth->year, $prevMonth->month) === 0;
    }

    /**
     * @param  array<int, int>  $userIds
     * @param  array<string, mixed>  $context
     */
    private function queuePush(WaEventType $event, array $userIds, array $context, string $scope): void
    {
        if ($userIds === []) {
            return;
        }

        // Dedup mengikuti WhatsApp: harian, bulanan untuk event tier-1, dan periode
        // laporan ikut masuk kunci. Tanpa periode, unit yang mengajukan validasi
        // September lalu Oktober di hari yang sama dikirimi WA dua kali tapi hanya
        // satu notifikasi, sehingga pengajuan kedua tampak tidak terjadi.
        $periodKey = ($context['month_year'] ?? $context['periode'] ?? '').':'.(
            $this->isTier1($event) ? now()->format('Y-m') : now()->format('Y-m-d')
        );

        if (! Cache::add("push_sent:{$event->value}:{$scope}:{$periodKey}", true, now()->addDay())) {
            return;
        }

        SendPushNotificationJob::dispatch($userIds, [
            'title' => 'SIMUTU',
            'body' => $this->renderTemplate($event->pushTemplate(), $context),
            'url' => $event->appPath(),
            // Satu tag per event per lingkup: kiriman ulang untuk hal yang sama
            // menimpa notifikasi lama alih-alih menumpuk di baki.
            'tag' => $event->value.'-'.$scope,
            'action_label' => 'Buka SIMUTU',
        ]);
    }

    private function buildPeriodKey(WaEventType $event, Unit $unit, array $context, bool $isTier1Event): string
    {
        if (in_array($event, [WaEventType::RevisionRequestSubmitted, WaEventType::ValidationRequested], true)) {
            $contextSlug = str_replace(' ', '-', strtolower($context['month_year'] ?? now()->format('Y-m')));

            return $contextSlug.':'.$unit->id;
        }

        if ($isTier1Event) {
            return now()->format('Y-m').':'.$unit->id;
        }

        return now()->format('Y-m-d');
    }

    private function isCircuitOpen(): bool
    {
        return $this->circuitBreaker->isOpen();
    }
}
