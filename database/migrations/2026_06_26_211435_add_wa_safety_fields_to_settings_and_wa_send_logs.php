<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        DB::table('settings')->insertOrIgnore([
            'key' => 'wa_daily_cap',
            'value' => '40',
            'description' => 'Batas pesan WA per hari untuk mengurangi risiko banned Fonnte',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('settings')
            ->where('key', 'wa_stagger_seconds')
            ->where('value', '5')
            ->update([
                'value' => '120',
                'description' => 'Jeda (detik) antar pesan dalam pengiriman massal',
                'updated_at' => now(),
            ]);

        Schema::table('wa_send_logs', function (Blueprint $table) {
            $table->string('trigger_label')->nullable()->after('triggered_by_user_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('wa_send_logs', function (Blueprint $table) {
            $table->dropColumn('trigger_label');
        });

        DB::table('settings')->where('key', 'wa_daily_cap')->delete();
    }
};
