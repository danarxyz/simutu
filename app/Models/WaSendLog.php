<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['fonnte_message_id', 'wa_notification_rule_id', 'unit_id', 'triggered_by_user_id', 'trigger_label', 'recipient_phone', 'recipient_name', 'message_sent', 'status', 'error_message', 'sent_at', 'scheduled_send_at',
    'is_test', 'forced_send', 'retried_from_log_id'])]
class WaSendLog extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'sent_at' => 'datetime',
            'scheduled_send_at' => 'datetime',
            'is_test' => 'boolean',
            'forced_send' => 'boolean',
        ];
    }

    public function rule(): BelongsTo
    {
        return $this->belongsTo(WaNotificationRule::class, 'wa_notification_rule_id');
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public function triggeredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'triggered_by_user_id');
    }
}
