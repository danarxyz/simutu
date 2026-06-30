<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('book_kamus_sections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('book_id')->constrained()->cascadeOnDelete();
            $table->enum('jenis_kamus', ['rs', 'unit']);
            $table->foreignId('unit_id')->nullable()->constrained()->nullOnDelete();
            $table->string('kunci_bab', 50); // sampul | pengantar | perdir
            $table->longText('konten')->nullable();
            $table->timestamps();
        });

        if (DB::getDriverName() === 'pgsql') {
            // NULLS NOT DISTINCT: NULL unit_id dianggap sama (Kamus RS tidak punya unit)
            // Requires PostgreSQL 15+
            DB::statement('
                CREATE UNIQUE INDEX unique_kamus_section
                ON book_kamus_sections (book_id, jenis_kamus, unit_id, kunci_bab)
                NULLS NOT DISTINCT
            ');
        } else {
            // SQLite (test environment): standard unique index, NULL != NULL behaviour OK for tests
            Schema::table('book_kamus_sections', function (Blueprint $table) {
                $table->unique(['book_id', 'jenis_kamus', 'unit_id', 'kunci_bab'], 'unique_kamus_section');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('book_kamus_sections');
    }
};
