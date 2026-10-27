<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\PicConflictException;
use App\Models\User;
use Illuminate\Support\Collection;

class UnitAssignmentService
{
    /**
     * Sync unit assignments for a user, with pivot data.
     *
     * @param  array<int, array{unit_id: int, jabatan_ttd: string|null}>  $assignments
     * @param  string|null  $role  Role yang baru saja di-assign. Diisi agar pemanggil yang
     *                             sudah tahu rolenya tidak memicu reload cache permission Spatie.
     *
     * @throws PicConflictException if a penanggungjawab_unit conflict is detected
     */
    public function syncUnits(User $user, array $assignments, ?string $role = null): void
    {
        $assignments = collect($assignments);

        $isPic = $role !== null
            ? $role === 'penanggungjawab_unit'
            : $user->hasRole('penanggungjawab_unit');

        if ($isPic && $assignments->isNotEmpty()) {
            $this->assertNoPicConflict($user, $assignments->pluck('unit_id'));
        }

        $user->units()->sync(
            $assignments
                ->mapWithKeys(fn ($a) => [$a['unit_id'] => [
                    'jabatan_ttd' => filled($a['jabatan_ttd'] ?? null) ? $a['jabatan_ttd'] : null,
                ]])
                ->all()
        );
    }

    private function assertNoPicConflict(User $user, Collection $unitIds): void
    {
        $conflictingNames = User::whereHas('roles', fn ($q) => $q->where('name', 'penanggungjawab_unit'))
            ->whereHas('units', fn ($q) => $q->whereIn('unit_id', $unitIds))
            ->where('id', '!=', $user->id)
            ->with('units')
            ->get()
            ->flatMap(fn ($u) => $u->units->whereIn('id', $unitIds)->pluck('name'));

        if ($conflictingNames->isNotEmpty()) {
            throw new PicConflictException($conflictingNames);
        }
    }
}
