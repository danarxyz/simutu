<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('indicator_unit_mappings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('book_indicator_id')->constrained('book_indicators')->cascadeOnDelete();
            $table->foreignId('unit_id')->constrained()->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['book_indicator_id', 'unit_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('indicator_unit_mappings');
    }
};
