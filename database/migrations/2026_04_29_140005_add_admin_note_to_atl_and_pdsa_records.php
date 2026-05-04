<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('atl_records', function (Blueprint $table) {
            $table->text('admin_note')->nullable()->after('status');
        });

        Schema::table('pdsa_records', function (Blueprint $table) {
            $table->text('admin_note')->nullable()->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('atl_records', function (Blueprint $table) {
            $table->dropColumn('admin_note');
        });

        Schema::table('pdsa_records', function (Blueprint $table) {
            $table->dropColumn('admin_note');
        });
    }
};
