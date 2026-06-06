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
        Schema::table('wa_send_logs', function (Blueprint $table) {
            $table->foreignId('retried_from_log_id')
                ->nullable()
                ->after('id')
                ->constrained('wa_send_logs')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('wa_send_logs', function (Blueprint $table) {
            $table->dropForeign(['retried_from_log_id']);
            $table->dropColumn('retried_from_log_id');
        });
    }
};
