<?php

declare(strict_types=1);

use App\Models\Setting;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        $defaults = [
            ['key' => 'push_reminder_enabled', 'value' => '1', 'description' => 'Aktifkan pengingat input harian lewat notifikasi aplikasi'],
            ['key' => 'push_reminder_first_hour', 'value' => '15', 'description' => 'Jam pengingat pertama input harian (0-23)'],
            ['key' => 'push_reminder_second_hour', 'value' => '20', 'description' => 'Jam pengingat susulan input harian (0-23)'],
        ];

        foreach ($defaults as $row) {
            Setting::firstOrCreate(['key' => $row['key']], $row);
        }
    }

    public function down(): void
    {
        Setting::whereIn('key', [
            'push_reminder_enabled',
            'push_reminder_first_hour',
            'push_reminder_second_hour',
        ])->delete();
    }
};
