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
        $template = \App\Models\WaTemplate::where('event_type', 'admin_data_edited')->first();

        if ($template && $template->rules()->count() === 0) {
            \App\Models\WaNotificationRule::create([
                'wa_template_id' => $template->id,
                'recipients'     => ['type' => 'pic'],
                'timing'         => null,
                'conditions'     => null,
                'is_active'      => true,
            ]);
        }
    }

    public function down(): void
    {
        // intentionally empty — data migration, no rollback needed
    }
};
