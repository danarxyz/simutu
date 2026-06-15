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
        Schema::create('indicator_validations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('submission_period_id')->constrained('submission_periods')->cascadeOnDelete();
            $table->foreignId('mapping_id')->constrained('indicator_unit_mappings')->cascadeOnDelete();
            $table->string('status', 20); // approved | rejected
            $table->foreignId('validated_by')->constrained('users');
            $table->timestamp('validated_at');
            $table->text('note')->nullable();
            $table->timestamps();

            $table->unique(['submission_period_id', 'mapping_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('indicator_validations');
    }
};
