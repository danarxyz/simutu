<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Add performance indexes for WA notification queries and daily input lookups.
     *
     * Based on query analysis:
     * - wa_notification_rules: always filtered by is_active + joined to wa_templates
     * - wa_templates: filtered by event_type + is_active in whereHas
     * - wa_send_logs: heavily filtered by status in dashboards, jobs, and widgets
     */
    public function up(): void
    {
        Schema::table('wa_notification_rules', function (Blueprint $table) {
            $table->index(['is_active'], 'wa_notif_rules_active_idx');
        });

        Schema::table('wa_templates', function (Blueprint $table) {
            $table->index(['event_type', 'is_active'], 'wa_templates_event_active_idx');
        });

        Schema::table('wa_send_logs', function (Blueprint $table) {
            $table->index(['status'], 'wa_send_logs_status_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('wa_notification_rules', function (Blueprint $table) {
            $table->dropIndex('wa_notif_rules_active_idx');
        });

        Schema::table('wa_templates', function (Blueprint $table) {
            $table->dropIndex('wa_templates_event_active_idx');
        });

        Schema::table('wa_send_logs', function (Blueprint $table) {
            $table->dropIndex('wa_send_logs_status_idx');
        });
    }
};
