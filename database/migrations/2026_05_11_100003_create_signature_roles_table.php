<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('signature_roles', function (Blueprint $table) {
            $table->id();
            $table->string('slot'); // 'verifikasi' | 'mengetahui'
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('label_jabatan'); // 'Ka. Komite Mutu' | 'Kabid Yanmed'
            $table->timestamp('active_since')->useCurrent();
            $table->timestamps();

            $table->unique('slot'); // one active record per slot, update in place when person changes
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('signature_roles');
    }
};
