<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('signature_roles', function (Blueprint $table) {
            $table->dropUnique(['slot']);
            $table->unsignedTinyInteger('sort_order')->default(0)->after('label_jabatan');
            $table->string('applies_to')->default('all')->after('sort_order'); // 'unit' | 'rs' | 'all'
            $table->unique(['slot', 'applies_to']);
        });
    }

    public function down(): void
    {
        Schema::table('signature_roles', function (Blueprint $table) {
            $table->dropUnique(['slot', 'applies_to']);
            $table->dropColumn(['sort_order', 'applies_to']);
            $table->unique('slot');
        });
    }
};
