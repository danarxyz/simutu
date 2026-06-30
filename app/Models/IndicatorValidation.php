<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class IndicatorValidation extends Model
{
    protected $fillable = [
        'submission_period_id',
        'mapping_id',
        'status',
        'validated_by',
        'validated_at',
        'note',
    ];

    protected $casts = [
        'validated_at' => 'datetime',
    ];

    public function submissionPeriod(): BelongsTo
    {
        return $this->belongsTo(SubmissionPeriod::class);
    }

    public function mapping(): BelongsTo
    {
        return $this->belongsTo(IndicatorUnitMapping::class, 'mapping_id');
    }

    public function validatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'validated_by');
    }
}
