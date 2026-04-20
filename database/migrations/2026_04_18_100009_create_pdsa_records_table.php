<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pdsa_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('mapping_id')->constrained('indicator_unit_mappings')->cascadeOnDelete();
            $table->tinyInteger('trigger_quarter');
            $table->integer('trigger_year_start');
            $table->text('plan')->nullable();
            $table->text('do_description')->nullable();
            $table->text('study')->nullable();
            $table->text('action_taken')->nullable();
            $table->string('status')->default('pending');
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamps();

            $table->unique(['mapping_id', 'trigger_quarter', 'trigger_year_start']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pdsa_records');
    }
};
