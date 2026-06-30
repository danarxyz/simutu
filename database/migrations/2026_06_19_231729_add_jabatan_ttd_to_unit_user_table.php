<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('unit_user', function (Blueprint $table) {
            $table->string('jabatan_ttd')->nullable()->after('unit_id');
        });
    }

    public function down(): void
    {
        Schema::table('unit_user', function (Blueprint $table) {
            $table->dropColumn('jabatan_ttd');
        });
    }
};
