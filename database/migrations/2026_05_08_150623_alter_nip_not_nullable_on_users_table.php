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
        // Backfill placeholder untuk row yang belum punya NIP
        DB::table('users')->whereNull('nip')->orderBy('id')->each(function ($user) {
            DB::table('users')->where('id', $user->id)->update([
                'nip' => 'NIP-' . str_pad((string) $user->id, 4, '0', STR_PAD_LEFT),
            ]);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('nip', 30)->nullable(false)->change();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('nip', 30)->nullable()->change();
        });
    }
};
