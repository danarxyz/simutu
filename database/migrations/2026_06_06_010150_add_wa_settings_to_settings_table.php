<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $defaults = [
            ['key' => 'wa_monthly_cap', 'value' => '800', 'description' => 'Batas pesan WA per bulan (konservatif, Fonnte limit 1000)'],
            ['key' => 'wa_quota_warning_threshold', 'value' => '300', 'description' => 'Sisa pesan WA untuk tampilkan peringatan'],
            ['key' => 'wa_stagger_seconds', 'value' => '5', 'description' => 'Jeda (detik) antar pesan dalam pengiriman massal'],
            ['key' => 'wa_cooldown_hours', 'value' => '6', 'description' => 'Cooldown per nomor penerima (jam)'],
        ];

        foreach ($defaults as $row) {
            \App\Models\Setting::firstOrCreate(['key' => $row['key']], $row);
        }
    }

    public function down(): void
    {
        \App\Models\Setting::whereIn('key', [
            'wa_monthly_cap', 'wa_quota_warning_threshold',
            'wa_stagger_seconds', 'wa_cooldown_hours',
        ])->delete();
    }
};
