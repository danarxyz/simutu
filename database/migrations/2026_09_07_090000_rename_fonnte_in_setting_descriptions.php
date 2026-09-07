<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Deskripsi setting kuota WA masih menyebut Fonnte. Teks ini ikut tampil
 * sebagai label subjek di audit log, jadi perlu ikut diganti ke KaiwaAI.
 */
return new class extends Migration
{
    private const RENAMES = [
        'wa_monthly_cap' => [
            'Batas pesan WA per bulan (konservatif, Fonnte limit 1000)',
            'Batas pesan WA per bulan (konservatif, kuota KaiwaAI 1000)',
        ],
        'wa_daily_cap' => [
            'Batas pesan WA per hari untuk mengurangi risiko banned Fonnte',
            'Batas pesan WA per hari untuk mengurangi risiko nomor pengirim diblokir WhatsApp',
        ],
    ];

    public function up(): void
    {
        foreach (self::RENAMES as $key => [$from, $to]) {
            DB::table('settings')
                ->where('key', $key)
                ->where('description', $from)
                ->update(['description' => $to]);
        }
    }

    public function down(): void
    {
        foreach (self::RENAMES as $key => [$from, $to]) {
            DB::table('settings')
                ->where('key', $key)
                ->where('description', $to)
                ->update(['description' => $from]);
        }
    }
};
