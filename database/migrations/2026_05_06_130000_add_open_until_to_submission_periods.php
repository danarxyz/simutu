<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('submission_periods', function (Blueprint $table) {
            $table->timestamp('open_until')->nullable()->after('open_reason');
        });
    }

    public function down(): void
    {
        Schema::table('submission_periods', function (Blueprint $table) {
            $table->dropColumn('open_until');
        });
    }
};
