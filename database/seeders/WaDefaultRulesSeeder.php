<?php

namespace Database\Seeders;

use App\Enums\WaEventType;
use App\Models\WaNotificationRule;
use App\Models\WaTemplate;
use Illuminate\Database\Seeder;

class WaDefaultRulesSeeder extends Seeder
{
    public function run(): void
    {
        // recipient_type dan timing default per event
        $defaults = [
            // Terjadwal
            WaEventType::GracePeriodReminder->value => [
                'recipients' => ['type' => 'pic'],
                'timing' => ['offset_days' => -3, 'time' => '08:00'],
                'conditions' => ['only_incomplete' => true],
            ],

            // Otomatis → ke unit (PIC)
            WaEventType::SubmissionLocked->value => [
                'recipients' => ['type' => 'pic'],
                'timing' => null,
                'conditions' => null,
            ],
            WaEventType::SubmissionOpened->value => [
                'recipients' => ['type' => 'pic'],
                'timing' => null,
                'conditions' => null,
            ],
            WaEventType::PeriodReopened->value => [
                'recipients' => ['type' => 'pic'],
                'timing' => null,
                'conditions' => null,
            ],
            WaEventType::AdminDataEdited->value => [
                'recipients' => ['type' => 'pic'],
                'timing' => null,
                'conditions' => null,
            ],

            // Otomatis → ke admin
            WaEventType::RevisionRequestSubmitted->value => [
                'recipients' => ['type' => 'admin_role'],
                'timing' => null,
                'conditions' => null,
            ],

            // Manual
            WaEventType::ManualReminder->value => [
                'recipients' => ['type' => 'pic'],
                'timing' => null,
                'conditions' => null,
            ],

            // Validasi pengisian
            WaEventType::ValidationRequested->value => [
                'recipients' => ['type' => 'pic'],
                'timing' => null,
                'conditions' => null,
            ],
            WaEventType::ValidationApproved->value => [
                'recipients' => ['type' => 'role', 'roles' => ['pengisi_data_unit']],
                'timing' => null,
                'conditions' => null,
            ],
            WaEventType::ValidationRejected->value => [
                'recipients' => ['type' => 'role', 'roles' => ['pengisi_data_unit']],
                'timing' => null,
                'conditions' => null,
            ],

            // Alur TTD laporan mutu
            WaEventType::LaporanUnitSiapDisetujui->value => [
                'recipients' => ['type' => 'atasan_unit'],
                'timing' => null,
                'conditions' => null,
            ],
            WaEventType::LaporanRsTerbit->value => [
                'recipients' => ['type' => 'admin_role', 'roles' => ['manajemen']],
                'timing' => null,
                'conditions' => null,
            ],
        ];

        $created = 0;
        foreach (WaEventType::cases() as $event) {
            $template = WaTemplate::where('event_type', $event)->first();

            if (! $template) {
                $this->command->warn("Template untuk {$event->label()} tidak ditemukan — skip.");

                continue;
            }

            $config = $defaults[$event->value] ?? [
                'recipients' => ['type' => 'pic'],
                'timing' => null,
                'conditions' => null,
            ];

            $exists = WaNotificationRule::where('wa_template_id', $template->id)->exists();
            if ($exists) {
                continue;
            }

            WaNotificationRule::create([
                'wa_template_id' => $template->id,
                'recipients' => $config['recipients'],
                'timing' => $config['timing'],
                'conditions' => $config['conditions'],
                'is_active' => true,
            ]);

            $created++;
        }

        $this->command->info("✓ {$created} aturan WA berhasil dibuat (sudah ada di-skip).");
    }
}
