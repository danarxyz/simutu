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
            $table->foreignId('triggered_by_user_id')->nullable()->constrained('users')->nullOnDelete()->after('unit_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('wa_send_logs', function (Blueprint $table) {
            $table->dropForeign(['triggered_by_user_id']);
            $table->dropColumn('triggered_by_user_id');
        });
    }
};
