<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('exports', function (Blueprint $table) {
            $table->dropForeign(['first_signer_id']);
            $table->dropForeign(['second_signer_id']);
            $table->dropColumn(['first_signer_id', 'first_signed_at', 'second_signer_id', 'second_signed_at']);
        });
    }

    public function down(): void
    {
        Schema::table('exports', function (Blueprint $table) {
            $table->foreignId('first_signer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('first_signed_at')->nullable();
            $table->foreignId('second_signer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('second_signed_at')->nullable();
        });
    }
};
