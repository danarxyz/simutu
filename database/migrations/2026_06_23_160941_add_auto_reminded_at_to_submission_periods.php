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
        Schema::table('submission_periods', function (Blueprint $table) {
            $table->timestamp('auto_reminded_at')->nullable()->after('open_reason');
        });
    }

    public function down(): void
    {
        Schema::table('submission_periods', function (Blueprint $table) {
            $table->dropColumn('auto_reminded_at');
        });
    }
};
