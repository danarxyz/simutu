<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('revision_requests', function (Blueprint $table) {
            $table->timestamp('open_until')->nullable()->after('admin_note');
        });
    }

    public function down(): void
    {
        Schema::table('revision_requests', function (Blueprint $table) {
            $table->dropColumn('open_until');
        });
    }
};
