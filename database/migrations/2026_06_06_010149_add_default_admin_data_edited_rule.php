<?php

use App\Models\WaNotificationRule;
use App\Models\WaTemplate;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $template = WaTemplate::where('event_type', 'admin_data_edited')->first();

        if ($template && $template->rules()->count() === 0) {
            WaNotificationRule::create([
                'wa_template_id' => $template->id,
                'recipients' => ['type' => 'pic'],
                'timing' => null,
                'conditions' => null,
                'is_active' => true,
            ]);
        }
    }

    public function down(): void
    {
        // intentionally empty — data migration, no rollback needed
    }
};
