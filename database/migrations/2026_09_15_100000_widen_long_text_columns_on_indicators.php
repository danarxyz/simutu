<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * formula dibentuk otomatis di Indicator::booted() dari numerator dan
     * denominator, yang masing-masing boleh sampai 250 karakter di form. Sebagai
     * varchar(255) kolom ini tidak muat untuk indikator bernarasi panjang
     * (mis. "Persentase Instruksi Dokter Telah Ditandatangani Dalam Waktu 1x24
     * Jam" menghasilkan 273 karakter): Postgres menolak barisnya dan pengguna
     * hanya melihat galat umum tanpa field yang bisa diperbaiki.
     *
     * besar_sample (form 500) dan cara_pengambilan_sample (form 300) punya
     * selisih yang sama antara batas form dan kolomnya.
     */
    public function up(): void
    {
        Schema::table('indicators', function (Blueprint $table) {
            $table->text('formula')->nullable()->change();
            $table->text('besar_sample')->nullable()->change();
            $table->text('cara_pengambilan_sample')->nullable()->change();
        });
    }

    /**
     * Gagal bila sudah ada isian lebih dari 255 karakter, dan memang sebaiknya
     * gagal daripada memotong kamus indikator diam-diam.
     */
    public function down(): void
    {
        Schema::table('indicators', function (Blueprint $table) {
            $table->string('formula')->nullable()->change();
            $table->string('besar_sample')->nullable()->change();
            $table->string('cara_pengambilan_sample')->nullable()->change();
        });
    }
};
