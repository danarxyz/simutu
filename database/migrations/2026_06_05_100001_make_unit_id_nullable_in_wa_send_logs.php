<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('wa_send_logs', function (Blueprint $table) {
            $table->foreignId('unit_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('wa_send_logs', function (Blueprint $table) {
            $table->foreignId('unit_id')->nullable(false)->change();
        });
    }
};
