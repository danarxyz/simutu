<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class AdminUserSeeder extends Seeder
{
    public function run(): void
    {
        $admin = User::firstOrCreate(
            ['username' => 'admin'],
            [
                'nip'          => '00000001',
                'name'         => 'Administrator',
                'email'        => 'admin@simutu.local',
                'password'     => config('auth.admin_default_password') ?: Str::password(32),
                'phone_number' => null,
                'signature_path' => 'signatures/admin.png',
                'auth_provider'  => 'local',
                'is_active'      => true,
            ]
        );

        $admin->assignRole('admin');
    }
}
