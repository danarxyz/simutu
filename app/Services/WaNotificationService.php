<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\WaEventType;
use App\Jobs\SendWaMessageJob;
use App\Models\Unit;
use App\Models\User;
use App\Models\WaNotificationRule;
use App\Models\WaSendLog;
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
            // conditions['only_incomplete'] enforcement is not yet implemented
            $recipients = $this->resolveRecipients($rule, $unit);

            foreach ($recipients as $recipient) {
                $this->processRecipient($rule, $unit, $recipient, $context);
            }
        }
    }

    private function resolveRecipients(WaNotificationRule $rule, Unit $unit): array
    {
        $type = $rule->recipients['type'] ?? 'pic';

        return match ($type) {
            'pic'            => $this->resolvePicRecipient($unit),
            'all_unit_users' => $this->resolveAllUnitUsers($unit),
            'role'           => $this->resolveByRole($unit, $rule->recipients['roles'] ?? []),
            'admin_role'     => $this->resolveAdminUsers($rule->recipients['roles'] ?? ['admin']),
            default          => [],
        };
    }

    private function resolvePicRecipient(Unit $unit): array
    {
        if (! $unit->pic_user_id) {
            return [['user' => null, 'error' => 'no_pic']];
        }

        $unit->loadMissing('picUser');
        $pic = $unit->picUser;

        return [['user' => $pic, 'error' => null]];
    }

    private function resolveAllUnitUsers(Unit $unit): array
    {
        $unit->loadMissing('users');
        return $unit->users->map(fn ($u) => ['user' => $u, 'error' => null])->toArray();
    }

    private function resolveByRole(Unit $unit, array $roles): array
    {
        $unit->loadMissing('users');
        return $unit->users
            ->filter(fn ($u) => $u->hasAnyRole($roles))
            ->map(fn ($u) => ['user' => $u, 'error' => null])
            ->values()
            ->toArray();
    }

    private function resolveAdminUsers(array $roles): array
    {
        return User::role($roles)->get()
            ->map(fn ($u) => ['user' => $u, 'error' => null])
            ->toArray();
    }

    private function processRecipient(WaNotificationRule $rule, Unit $unit, array $recipient, array $context): void
    {
        if ($recipient['error']) {
            WaSendLog::create([
                'wa_notification_rule_id' => $rule->id,
                'unit_id'                 => $unit->id,
                'recipient_phone'         => null,
                'recipient_name'          => null,
                'message_sent'            => null,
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
                'recipient_phone'         => null,
                'recipient_name'          => $user->name,
                'message_sent'            => null,
                'status'                  => 'failed',
                'error_message'           => 'no_phone_number',
            ]);
            return;
        }

        // Normalize phone early so we can use it in idempotency check
        $phone = $this->normalizePhone($user->phone_number);

        // Idempotency: skip if already sent today for same rule + unit + recipient
        $alreadySent = WaSendLog::where('wa_notification_rule_id', $rule->id)
            ->where('unit_id', $unit->id)
            ->where('recipient_phone', $phone)
            ->where('status', 'sent')
            ->whereDate('sent_at', today())
            ->exists();

        if ($alreadySent) {
            return;
        }

        $message = $this->renderTemplate($rule->template->body, $context);

        $log = WaSendLog::create([
            'wa_notification_rule_id' => $rule->id,
            'unit_id'                 => $unit->id,
            'recipient_phone'         => $phone,
            'recipient_name'          => $user->name,
            'message_sent'            => $message,
            'status'                  => 'pending',
        ]);

        SendWaMessageJob::dispatch($log->id, $phone, $message)
            ->when(
                $rule->template->event_type === WaEventType::ManualReminder->value,
                fn ($job) => $job->delay(now()->addMinutes(10))
            );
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
