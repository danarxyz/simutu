<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->unsignedSmallInteger('failed_login_attempts')->default(0)->after('password');
            $table->unsignedTinyInteger('soft_lock_count')->default(0)->after('failed_login_attempts');
            $table->timestamp('locked_at')->nullable()->after('soft_lock_count');
            $table->timestamp('lock_expires_at')->nullable()->after('locked_at');
            $table->string('lock_type', 10)->nullable()->after('lock_expires_at'); // 'soft' | 'hard'
            $table->timestamp('last_login_at')->nullable()->after('lock_type');
            $table->timestamp('password_changed_at')->nullable()->after('last_login_at');
            $table->boolean('password_change_required')->default(false)->after('password_changed_at');
            $table->timestamp('temp_password_set_at')->nullable()->after('password_change_required');
            $table->timestamp('temp_password_expires_at')->nullable()->after('temp_password_set_at');
            $table->unsignedSmallInteger('password_reset_count')->default(0)->after('temp_password_expires_at');
            $table->timestamp('last_password_reset_at')->nullable()->after('password_reset_count');

            $table->index('lock_type');
            $table->index('last_password_reset_at');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['lock_type']);
            $table->dropIndex(['last_password_reset_at']);
            $table->dropColumn([
                'failed_login_attempts', 'soft_lock_count',
                'locked_at', 'lock_expires_at', 'lock_type',
                'last_login_at',
                'password_changed_at', 'password_change_required',
                'temp_password_set_at', 'temp_password_expires_at',
                'password_reset_count', 'last_password_reset_at',
            ]);
        });
    }
};
