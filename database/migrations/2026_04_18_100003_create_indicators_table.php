<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('indicators', function (Blueprint $table) {
            $table->id();

            // Identitas
            $table->string('judul_indikator');
            $table->text('dasar_pemikiran')->nullable();
            $table->string('dimensi_mutu')->nullable();
            $table->text('tujuan_peningkatan_mutu')->nullable();
            $table->text('definisi_operasional')->nullable();

            // Klasifikasi
            $table->string('jenis_indikator')->nullable();
            $table->string('satuan_pengukur')->nullable();
            $table->string('layer');

            // Formula
            $table->text('numerator')->nullable();
            $table->text('denominator')->nullable();
            $table->string('formula')->nullable();
            $table->decimal('target_pencapaian', 8, 2)->nullable();
            $table->string('target_type')->default('maximize');

            // Kriteria
            $table->text('kriteria_inklusi')->nullable();
            $table->text('kriteria_eksklusi')->nullable();

            // Metodologi
            $table->string('metode_pengumpulan_data')->nullable();
            $table->string('sumber_data')->nullable();
            $table->string('instrumen_pengambilan_data')->nullable();
            $table->string('besar_sample')->nullable();
            $table->string('cara_pengambilan_sample')->nullable();
            $table->string('periode_pengumpulan_data')->nullable();
            $table->string('penyajian_data')->nullable();
            $table->string('periode_analisa_dan_pelaporan')->nullable();
            $table->string('penanggung_jawab')->nullable();

            $table->boolean('is_active')->default(true);
            $table->json('draft_data')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('indicators');
    }
};
