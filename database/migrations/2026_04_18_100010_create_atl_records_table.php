<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('atl_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('mapping_id')->constrained('indicator_unit_mappings')->cascadeOnDelete();
            $table->tinyInteger('period_month');
            $table->integer('period_year');
            $table->text('root_cause')->nullable();
            $table->text('action_plan')->nullable();
            $table->string('status')->default('pending');
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamps();

            $table->unique(['mapping_id', 'period_month', 'period_year']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('atl_records');
    }
};
