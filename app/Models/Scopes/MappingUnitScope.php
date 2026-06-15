<?php

namespace App\Models\Scopes;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

class MappingUnitScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        if (auth()->check() && auth()->user()->hasAnyRole(['pengisi_data_unit', 'penanggungjawab_unit'])) {
            $unitIds = auth()->user()->units->pluck('id');
            $builder->whereHas('mapping', fn ($q) => $q->whereIn('unit_id', $unitIds));
        }
    }
}
