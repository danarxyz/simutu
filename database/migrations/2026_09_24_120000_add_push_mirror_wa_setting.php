<?php

declare(strict_types=1);

use App\Models\Setting;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        Setting::firstOrCreate(
            ['key' => 'push_mirror_wa'],
            ['value' => '1', 'description' => 'Kirim juga notifikasi aplikasi setiap kali SIMUTU mengirim WhatsApp'],
        );
    }

    public function down(): void
    {
        Setting::where('key', 'push_mirror_wa')->delete();
    }
};
