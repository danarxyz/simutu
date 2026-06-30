<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('wa_send_logs', function (Blueprint $table) {
            $table->string('recipient_phone')->nullable()->change();
            $table->string('recipient_name')->nullable()->change();
            $table->text('message_sent')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('wa_send_logs', function (Blueprint $table) {
            $table->string('recipient_phone')->nullable(false)->change();
            $table->string('recipient_name')->nullable(false)->change();
            $table->text('message_sent')->nullable(false)->change();
        });
    }
};
