<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('wa_send_logs', function (Blueprint $table) {
            $table->string('fonnte_message_id')->nullable()->after('id');
            $table->index('fonnte_message_id');
        });
    }

    public function down(): void
    {
        Schema::table('wa_send_logs', function (Blueprint $table) {
            $table->dropIndex(['fonnte_message_id']);
            $table->dropColumn('fonnte_message_id');
        });
    }
};
