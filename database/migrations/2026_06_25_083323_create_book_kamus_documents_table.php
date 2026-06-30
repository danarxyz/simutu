<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('book_kamus_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('book_id')->constrained()->cascadeOnDelete();
            $table->string('jenis_kamus', 10); // 'rs' | 'unit'
            $table->foreignId('unit_id')->nullable()->constrained()->nullOnDelete();
            $table->string('document_type', 50); // 'cover' | 'approval' | 'director_regulation'
            $table->string('file_path', 500);
            $table->string('original_name', 500);
            $table->string('mime_type', 100)->default('application/pdf');
            $table->unsignedBigInteger('file_size');
            $table->unsignedSmallInteger('page_count')->nullable();
            $table->string('status', 20)->default('active'); // 'active' | 'replaced' | 'failed'
            $table->text('validation_error')->nullable();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('uploaded_at')->nullable();
            $table->foreignId('replaced_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('replaced_at')->nullable();
            $table->timestamps();
        });

        // Satu active document per slot
        DB::statement(
            "CREATE UNIQUE INDEX book_kamus_documents_active_slot_unique
             ON book_kamus_documents (book_id, jenis_kamus, COALESCE(unit_id, 0), document_type)
             WHERE status = 'active'"
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('book_kamus_documents');
    }
};
