<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('wa_send_logs', function (Blueprint $table) {
            $table->renameColumn('fonnte_message_id', 'provider_message_id');
        });

        DB::table('settings')->where('key', 'fonnte_token')->delete();
        DB::table('settings')->where('key', 'fonnte_webhook_secret')->update(['key' => 'wa_webhook_secret']);
    }

    public function down(): void
    {
        Schema::table('wa_send_logs', function (Blueprint $table) {
            $table->renameColumn('provider_message_id', 'fonnte_message_id');
        });

        DB::table('settings')->where('key', 'wa_webhook_secret')->update(['key' => 'fonnte_webhook_secret']);
    }
};
