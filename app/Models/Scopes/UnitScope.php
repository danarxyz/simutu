<?php

namespace App\Models\Scopes;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

class UnitScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        if (auth()->check() && auth()->user()->hasAnyRole(['pengisi_data_unit', 'penanggungjawab_unit'])) {
            $unitIds = auth()->user()->units->pluck('id');
            $builder->whereIn('unit_id', $unitIds);
        }
    }
}
