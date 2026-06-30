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
            $table->boolean('is_test')->default(false)->after('sent_at');
            $table->boolean('forced_send')->default(false)->after('is_test');
        });
    }

    public function down(): void
    {
        Schema::table('wa_send_logs', function (Blueprint $table) {
            $table->dropColumn(['is_test', 'forced_send']);
        });
    }
};
