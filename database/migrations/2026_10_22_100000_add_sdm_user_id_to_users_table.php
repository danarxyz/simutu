<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            // Satu-satunya penanda stabil milik Sistem SDM. Nama bisa dikoreksi
            // ejaannya dan NIP bisa diperbaiki, jadi keduanya tidak dipakai
            // sebagai kunci tautan. Unique mencegah satu pegawai SDM menempel
            // ke dua akun SIMUTU bila dua permintaan login datang hampir
            // bersamaan.
            $table->unsignedBigInteger('sdm_user_id')->nullable()->unique()->after('id');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropUnique(['sdm_user_id']);
            $table->dropColumn('sdm_user_id');
        });
    }
};
