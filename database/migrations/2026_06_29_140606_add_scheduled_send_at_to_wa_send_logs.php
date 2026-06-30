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
            $table->timestamp('scheduled_send_at')->nullable()->after('sent_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('wa_send_logs', function (Blueprint $table) {
            $table->dropColumn('scheduled_send_at');
        });
    }
};
