<?php

namespace Database\Factories;

use App\Enums\ExportStatus;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

class ExportFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id'    => User::factory(),
            'type'       => 'laporan_inm',
            'status'     => ExportStatus::Ready,
            'file_path'  => null,
            'expires_at' => now()->addDays(7),
        ];
    }
}
