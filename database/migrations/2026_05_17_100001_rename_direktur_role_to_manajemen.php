<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('roles')->where('name', 'direktur')->update(['name' => 'manajemen']);
    }

    public function down(): void
    {
        DB::table('roles')->where('name', 'manajemen')->update(['name' => 'direktur']);
    }
};
