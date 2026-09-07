<?php

declare(strict_types=1);

namespace App\Models;

use App\Services\Wa\WaFailureClassifier;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['provider_message_id', 'wa_notification_rule_id', 'unit_id', 'triggered_by_user_id', 'trigger_label', 'period_key', 'recipient_phone', 'recipient_name', 'message_sent', 'status', 'error_message', 'sent_at', 'scheduled_at',
    'is_test', 'forced_send', 'retried_from_log_id'])]
class WaSendLog extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'sent_at' => 'datetime',
            'scheduled_at' => 'datetime',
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

    public static function heldCount(): int
    {
        return static::where('status', 'held')->count();
    }

    public static function stuckCount(?int $afterMinutes = null): int
    {
        $afterMinutes ??= (int) config('wa.stuck_after_minutes', 15);

        return static::whereIn('status', ['queued', 'pending'])
            ->where('created_at', '<', now()->subMinutes($afterMinutes))
            ->count();
    }

    /** @return array{retryable: int, permanent: int} */
    public static function failedLast24hBreakdown(): array
    {
        $failed = static::where('status', 'failed')
            ->where('created_at', '>=', now()->subDay())
            ->get(['id', 'error_message']);

        $retryable = $failed->filter(fn ($m) => WaFailureClassifier::isRetryable($m->error_message))->count();

        return ['retryable' => $retryable, 'permanent' => $failed->count() - $retryable];
    }

    public static function hasBacklogWork(): bool
    {
        return static::heldCount() > 0
            || static::stuckCount() > 0
            || static::failedLast24hBreakdown()['retryable'] > 0;
    }
}
