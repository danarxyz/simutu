<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wa_templates', function (Blueprint $table) {
            $table->id();
            $table->string('event_type'); // WaEventType enum value
            $table->string('name');
            $table->text('body');
            $table->jsonb('available_vars')->default('[]');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('wa_notification_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('wa_template_id')->constrained('wa_templates')->cascadeOnDelete();
            $table->jsonb('recipients'); // {type: "pic"|"role"|"all_unit_users", roles?: [...]}
            $table->jsonb('timing')->nullable(); // {offset_days: -3, time: "08:00"} null = immediate
            $table->jsonb('conditions')->nullable(); // {only_incomplete: true} null = always
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('wa_send_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('wa_notification_rule_id')->nullable()->constrained('wa_notification_rules')->nullOnDelete();
            $table->foreignId('unit_id')->constrained('units')->cascadeOnDelete();
            $table->string('recipient_phone');
            $table->string('recipient_name');
            $table->text('message_sent');
            $table->string('status')->default('pending'); // pending, sent, failed
            $table->string('error_message')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wa_send_logs');
        Schema::dropIfExists('wa_notification_rules');
        Schema::dropIfExists('wa_templates');
    }
};
