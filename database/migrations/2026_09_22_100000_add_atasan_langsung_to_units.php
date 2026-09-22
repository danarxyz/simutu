<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Kotak "Disetujui oleh" di laporan bulanan diisi atasan langsung unit, dan
     * atasannya berbeda tiap unit (Kabid untuk unit klinis, Kabag untuk non
     * klinis). SignatureRole hanya mengenal cakupan unit/rs/all, tidak per unit,
     * jadi penunjukannya disimpan di unit masing-masing.
     */
    public function up(): void
    {
        Schema::table('units', function (Blueprint $table) {
            $table->foreignId('atasan_user_id')->nullable()->after('pic_user_id')->constrained('users')->nullOnDelete();
            $table->string('jabatan_atasan')->nullable()->after('atasan_user_id');
        });
    }

    public function down(): void
    {
        Schema::table('units', function (Blueprint $table) {
            $table->dropConstrainedForeignId('atasan_user_id');
            $table->dropColumn('jabatan_atasan');
        });
    }
};
