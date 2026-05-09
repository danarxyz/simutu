<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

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
                'password'     => 'admin12345',
                'phone_number' => '081234567890',
                'signature_path' => 'signatures/admin.png',
                'auth_provider'  => 'local',
                'is_active'      => true,
            ]
        );

        $admin->assignRole('admin');
    }
}
