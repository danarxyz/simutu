<?php

namespace App\Models;

use App\Models\Scopes\UnitScope;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[ScopedBy([UnitScope::class])]
#[Fillable(['mapping_id', 'period_month', 'period_year', 'root_cause', 'action_plan', 'status', 'submitted_by', 'submitted_at'])]
class AtlRecord extends Model
{

    protected function casts(): array
    {
        return ['submitted_at' => 'datetime'];
    }

    public function mapping(): BelongsTo
    {
        return $this->belongsTo(IndicatorUnitMapping::class);
    }

    public function submittedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by')->withTrashed();
    }
}
