<?php

declare(strict_types=1);

use App\Models\Setting;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Mode Latihan tidak punya kolom "aktif" sendiri: terisinya
     * training_mode_started_at ADALAH penandanya. Satu sumber kebenaran, jadi
     * tidak ada kondisi "aktif tapi tanpa jam mulai" yang bisa membuat
     * pembersihan menghapus baris tanpa batas waktu.
     */
    public function up(): void
    {
        $rows = [
            'training_mode_started_at' => 'Waktu mulai Mode Latihan. Terisi berarti mode sedang aktif; kosong berarti tidak aktif.',
            'training_mode_started_by' => 'ID pengguna yang menyalakan Mode Latihan',
            'training_mode_unit_ids' => 'ID unit peserta latihan, dipisah koma. Hanya data unit ini yang boleh dibersihkan.',
            'training_mode_restore' => 'Nilai pengaturan sebelum Mode Latihan menimpanya, untuk dipulihkan saat mode dimatikan (JSON)',
        ];

        foreach ($rows as $key => $description) {
            Setting::firstOrCreate(['key' => $key], ['value' => '', 'description' => $description]);
        }
    }

    public function down(): void
    {
        Setting::whereIn('key', [
            'training_mode_started_at',
            'training_mode_started_by',
            'training_mode_unit_ids',
            'training_mode_restore',
        ])->delete();
    }
};
