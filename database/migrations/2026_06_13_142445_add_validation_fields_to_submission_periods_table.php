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
        Schema::table('submission_periods', function (Blueprint $table) {
            $table->string('validation_status', 20)->nullable()->after('open_until');
            $table->timestamp('submitted_at')->nullable()->after('validation_status');
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete()->after('submitted_at');
            $table->foreignId('validated_by')->nullable()->constrained('users')->nullOnDelete()->after('submitted_by');
            $table->timestamp('validated_at')->nullable()->after('validated_by');
            $table->text('rejection_note')->nullable()->after('validated_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('submission_periods', function (Blueprint $table) {
            $table->dropConstrainedForeignId('submitted_by');
            $table->dropConstrainedForeignId('validated_by');
            $table->dropColumn(['validation_status', 'submitted_at', 'validated_at', 'rejection_note']);
        });
    }
};
