<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RolesAndPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        foreach (['admin', 'pengisi_data_unit', 'penanggungjawab_unit', 'manajemen', 'direktur'] as $role) {
            Role::firstOrCreate(['name' => $role]);
        }
    }
}
