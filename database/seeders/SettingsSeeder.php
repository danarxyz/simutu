<?php

namespace Database\Seeders;

use App\Models\Setting;
use Illuminate\Database\Seeder;

class SettingsSeeder extends Seeder
{
    public function run(): void
    {
        Setting::firstOrCreate(
            ['key' => 'grace_period_days'],
            ['value' => '5', 'description' => 'Jumlah hari grace period setelah akhir bulan sebelum periode terkunci otomatis']
        );

        Setting::firstOrCreate(
            ['key' => 'admin_wa_number'],
            ['value' => '', 'description' => 'Nomor WhatsApp Admin untuk deep link wa.me (format: 628xxxxxxxxx)']
        );

        Setting::firstOrCreate(
            ['key' => 'laporan_form_prefix'],
            ['value' => '02', 'description' => 'Nomor urut form pada header PDF laporan (contoh: 02 → 02/IGD/2025)']
        );
    }
}
