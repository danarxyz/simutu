<?php

declare(strict_types=1);

use App\Models\Setting;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        Setting::firstOrCreate(
            ['key' => 'training_mode_backup_file'],
            ['value' => '', 'description' => 'Nama arsip backup yang dibuat otomatis sebelum sesi latihan terakhir'],
        );
    }

    public function down(): void
    {
        Setting::where('key', 'training_mode_backup_file')->delete();
    }
};
