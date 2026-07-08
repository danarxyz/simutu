<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Orkestrator data demo lengkap "dunia nyata" untuk SEMUA fitur SIMUTU.
 *
 * Dipanggil eksplisit (tidak terikat app()->isLocal()), aman di VPS staging:
 *   php artisan db:seed --class=Database\\Seeders\\DemoDataSeeder
 *
 * Semua sub-seeder idempotent — aman dijalankan berulang tanpa duplikasi.
 * Foundation (roles/settings/admin) + master data + core feature + 5 seeder gap.
 */
class DemoDataSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            // Foundation (idempotent)
            RolesAndPermissionsSeeder::class,
            SettingsSeeder::class,
            AdminUserSeeder::class,
            WaDefaultTemplatesSeeder::class,
            WaDefaultRulesSeeder::class,

            // Master data + core feature (users, units, indikator, buku,
            // mapping, submission period, daily input, ATL, PDSA, revisi)
            DevSeeder::class,
            FullDataSeeder::class,

            // Gap fitur
            SignatureRoleSeeder::class,
            ExportHistorySeeder::class,
            WaSendLogSeeder::class,
            ActivityLogSeeder::class,
            NotificationSeeder::class,
        ]);
    }
}
