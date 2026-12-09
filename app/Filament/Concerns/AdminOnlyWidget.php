<?php

namespace App\Filament\Concerns;

/**
 * Halaman Filament hanya memeriksa akses saat dibuka, sedangkan widget adalah
 * komponen Livewire tersendiri yang tetap dilayani dari tab lama. Karena itu
 * role diperiksa ulang di setiap request widget.
 */
trait AdminOnlyWidget
{
    public static function canView(): bool
    {
        return auth()->user()?->hasRole('admin') ?? false;
    }

    public function bootAdminOnlyWidget(): void
    {
        abort_unless(static::canView(), 403);
    }
}
