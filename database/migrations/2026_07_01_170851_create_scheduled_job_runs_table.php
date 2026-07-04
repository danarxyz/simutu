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
        Schema::create('scheduled_job_runs', function (Blueprint $table) {
            $table->id();
            $table->string('job_name');
            $table->string('period_type');
            $table->unsignedTinyInteger('period_month')->nullable();
            $table->unsignedTinyInteger('period_quarter')->nullable();
            $table->unsignedInteger('period_year');
            $table->string('period_key');
            $table->string('status')->default('running');
            $table->timestamp('started_at');
            $table->timestamp('finished_at')->nullable();
            $table->unsignedInteger('records_created')->default(0);
            $table->unsignedInteger('notifications_sent')->default(0);
            $table->text('error_message')->nullable();
            $table->timestamps();

            $table->unique(['job_name', 'period_key']);
            $table->index(['job_name', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('scheduled_job_runs');
    }
};
