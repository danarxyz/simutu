<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Draft indikator yang belum selesai dulu ditandai lewat sesi browser. Login
 * ulang menghapus sesi, sehingga draftnya menjadi yatim: barisnya tetap ada di
 * database tetapi tidak bisa ditemukan lagi dari layar mana pun, dan pengguna
 * melihat form kosong seolah pekerjaannya hilang.
 *
 * Kepemilikan disimpan di baris draftnya sendiri supaya bertahan melewati login.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('indicators', function (Blueprint $table) {
            $table->foreignId('draft_owner_id')->nullable()
                ->after('draft_data')
                ->constrained('users')
                ->nullOnDelete();
        });

        // Draft yang sudah telanjur yatim tidak bisa dipulihkan ke pemiliknya:
        // satu-satunya penandanya ada di sesi yang sudah hilang. Dibiarkan
        // tanpa pemilik dan tetap tersembunyi dari Kamus, bukan dihapus, karena
        // isinya pekerjaan pengguna.
        $yatim = DB::table('indicators')->whereNotNull('draft_data')->count();

        if ($yatim > 0) {
            echo "  {$yatim} draft lama tanpa pemilik dibiarkan tersimpan.".PHP_EOL;
        }
    }

    public function down(): void
    {
        Schema::table('indicators', function (Blueprint $table) {
            $table->dropConstrainedForeignId('draft_owner_id');
        });
    }
};
