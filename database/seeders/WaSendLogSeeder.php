<?php

namespace Database\Seeders;

use App\Models\Unit;
use App\Models\User;
use App\Models\WaNotificationRule;
use App\Models\WaSendLog;
use Carbon\Carbon;
use Illuminate\Database\Seeder;

/**
 * Riwayat pengiriman notifikasi WA (sent/failed/pending) untuk mengisi WaNotificationLog.
 * Tertaut ke rule + template yang sudah di-seed FullDataSeeder.
 *
 * Idempotent: dilewati bila tabel sudah berisi log.
 */
class WaSendLogSeeder extends Seeder
{
    public function run(): void
    {
        if (WaSendLog::query()->exists()) {
            return;
        }

        $rules = WaNotificationRule::with('template')->get();
        if ($rules->isEmpty()) {
            return;
        }

        $recipients = User::whereIn('username', ['manager.igd', 'manager.ranap', 'manager.lab', 'operator.igd', 'operator.ranap', 'operator.lab'])
            ->get()
            ->map(fn ($u) => [
                'unit_code' => str_contains($u->username, 'igd') ? 'IGD' : (str_contains($u->username, 'ranap') ? 'RANAP' : 'LAB'),
                'phone'     => $u->phone_number ?: '628' . random_int(1000000000, 9999999999),
                'name'      => $u->name,
            ])
            ->all();

        $units = Unit::whereIn('code', ['IGD', 'RANAP', 'LAB'])->get()->keyBy('code');

        $errors = [
            'Nomor tujuan tidak terdaftar di WhatsApp',
            'Device Fonnte sedang disconnect',
            'Rate limit API tercapai, coba lagi nanti',
        ];

        for ($i = 0; $i < 36; $i++) {
            $rule = $rules->random();
            $rcpt = $recipients[array_rand($recipients)];
            $unit = $units[$rcpt['unit_code']] ?? $units->first();

            // 75% sent, 15% failed, 10% pending
            $roll   = random_int(1, 100);
            $status = $roll <= 75 ? 'sent' : ($roll <= 90 ? 'failed' : 'pending');

            $sentAt = Carbon::now()->subDays(random_int(0, 90))->setTime(random_int(7, 17), random_int(0, 59));

            WaSendLog::create([
                'wa_notification_rule_id' => $rule->id,
                'unit_id'                 => $unit->id,
                'recipient_phone'         => $rcpt['phone'],
                'recipient_name'          => $rcpt['name'],
                'message_sent'            => $this->renderBody($rule->template?->body, $unit->name, $rcpt['name']),
                'status'                  => $status,
                'error_message'           => $status === 'failed' ? $errors[array_rand($errors)] : null,
                'sent_at'                 => $status === 'sent' ? $sentAt : null,
                'created_at'              => $sentAt,
                'updated_at'              => $sentAt,
            ]);
        }
    }

    private function renderBody(?string $body, string $unitName, string $picName): string
    {
        $body ??= 'Halo {nama_pic}, pengingat pengisian indikator mutu untuk unit {nama_unit}.';

        return strtr($body, [
            '{nama_unit}' => $unitName,
            '{unit}'      => $unitName,
            '{nama_pic}'  => $picName,
            '{pic}'       => $picName,
        ]);
    }
}
