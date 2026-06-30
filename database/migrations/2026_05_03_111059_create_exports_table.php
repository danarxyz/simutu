<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('exports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('type'); // laporan_rs_pdf, laporan_rs_excel, laporan_unit_pdf, laporan_unit_excel, pdsa_pdf
            $table->string('status')->default('processing'); // processing, ready, pending_second_signature, signed, failed, expired
            $table->jsonb('filters')->nullable();
            $table->string('file_path')->nullable();
            $table->string('signed_file_path')->nullable();
            $table->foreignId('first_signer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('first_signed_at')->nullable();
            $table->foreignId('second_signer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('second_signed_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'status']);
            $table->index(['status', 'expires_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('exports');
    }
};
