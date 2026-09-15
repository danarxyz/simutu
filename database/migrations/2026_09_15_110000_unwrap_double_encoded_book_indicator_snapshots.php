<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * "Salin dari Buku Sebelumnya" dan halaman Pemetaan Indikator menyimpan
     * snapshot_data lewat json_encode(), padahal BookIndicator sudah meng-cast
     * kolom itu sebagai array. Yang tersimpan adalah string JSON di dalam JSON,
     * sehingga setiap pembaca $snapshot['judul_indikator'] (laporan, Figura
     * Mutu, monitoring) berhenti dengan TypeError. Baris seperti itu dibuka
     * satu lapis di sini.
     */
    public function up(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement(<<<'SQL'
            UPDATE book_indicators
            SET snapshot_data = (snapshot_data #>> '{}')::json
            WHERE json_typeof(snapshot_data) = 'string'
        SQL);
    }

    /**
     * Tidak dikembalikan: bentuk lama adalah kerusakan, bukan data.
     */
    public function down(): void {}
};
