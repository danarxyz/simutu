<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * PDF Kamus RS mencetak blok "Lampiran Peraturan Direktur" (Tanggal, Nomor,
     * Tentang) di atas daftar isi, tapi sebelumnya tidak ada tempat mengisi
     * ketiganya sehingga selalu kosong. Data SK diisi sekali per tahun buku.
     */
    public function up(): void
    {
        Schema::table('books', function (Blueprint $table) {
            $table->string('peraturan_nomor')->nullable()->after('title');
            $table->date('peraturan_tanggal')->nullable()->after('peraturan_nomor');
            $table->string('peraturan_tentang')->nullable()->after('peraturan_tanggal');
        });
    }

    public function down(): void
    {
        Schema::table('books', function (Blueprint $table) {
            $table->dropColumn(['peraturan_nomor', 'peraturan_tanggal', 'peraturan_tentang']);
        });
    }
};
