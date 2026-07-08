<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            RolesAndPermissionsSeeder::class,
            SettingsSeeder::class,
            AdminUserSeeder::class,
            WaDefaultTemplatesSeeder::class,
            WaDefaultRulesSeeder::class,
        ]);

        if (app()->isLocal()) {
            $this->call([
                DevSeeder::class,
                FullDataSeeder::class,
            ]);
        }
    }
}
