<?php

namespace App\Observers;

use App\Models\Unit;
use Illuminate\Validation\ValidationException;

class UnitObserver
{
    public function deleting(Unit $unit): void
    {
        $hasMappings = $unit->mappings()->exists();

        if ($hasMappings) {
            throw ValidationException::withMessages([
                'unit' => 'Unit tidak dapat dihapus karena masih memiliki pemetaan indikator aktif.',
            ]);
        }
    }
}
