<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('settings')->insertOrIgnore([
            'key' => 'wa_daily_user_cap',
            'value' => '2',
            'description' => 'Batas pesan WA otomatis per penerima per hari',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('wa_confirmed_at')->nullable()->after('wa_opt_out');
            $table->timestamp('wa_last_onboarding_sent_at')->nullable()->after('wa_confirmed_at');
        });

        DB::table('users')
            ->whereNotNull('phone_number')
            ->where('phone_number', '!=', '')
            ->update(['wa_confirmed_at' => now()]);
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['wa_confirmed_at', 'wa_last_onboarding_sent_at']);
        });

        DB::table('settings')->where('key', 'wa_daily_user_cap')->delete();
    }
};
