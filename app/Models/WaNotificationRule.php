<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['wa_template_id', 'recipients', 'timing', 'conditions', 'is_active'])]
class WaNotificationRule extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'recipients' => 'array',
            'timing'     => 'array',
            'conditions' => 'array',
            'is_active'  => 'boolean',
        ];
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(WaTemplate::class, 'wa_template_id');
    }

    public function logs(): HasMany
    {
        return $this->hasMany(WaSendLog::class);
    }
}
