<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('book_indicators', function (Blueprint $table) {
            $table->id();
            $table->foreignId('book_id')->constrained()->cascadeOnDelete();
            $table->foreignId('indicator_id')->constrained()->cascadeOnDelete();
            $table->json('snapshot_data');
            $table->timestamps();

            $table->unique(['book_id', 'indicator_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('book_indicators');
    }
};
