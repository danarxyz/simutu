<?php

namespace Database\Seeders;

use App\Enums\WaEventType;
use App\Models\WaTemplate;
use Illuminate\Database\Seeder;

class WaDefaultTemplatesSeeder extends Seeder
{
    public function run(): void
    {
        foreach (WaEventType::cases() as $event) {
            WaTemplate::firstOrCreate(
                ['event_type' => $event],
                [
                    'name' => $event->label(),
                    'body' => $event->exampleBody(),
                    'available_vars' => $event->availableVars(),
                    'is_active' => true,
                ]
            );
        }

        $this->command->info('✓ '.count(WaEventType::cases()).' template WA berhasil dibuat (sudah ada di-skip).');
    }
}
