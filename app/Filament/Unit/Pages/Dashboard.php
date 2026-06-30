<?php

namespace App\Filament\Unit\Pages;

use Illuminate\Support\Facades\Auth;

class Dashboard extends \Filament\Pages\Dashboard
{
    protected static ?string $title = 'Beranda';

    public function getColumns(): int | array
    {
        return 1;
    }

    public function getHeading(): string
    {
        return match (true) {
            now()->hour < 12 => 'Selamat pagi',
            now()->hour < 15 => 'Selamat siang',
            now()->hour < 18 => 'Selamat sore',
            default          => 'Selamat malam',
        };
    }

    public function getSubheading(): ?string
    {
        $user = Auth::user();
        $unit = $user->units()->orderBy('units.name')->first();
        return $unit ? "{$unit->code} — {$unit->name}" : null;
    }
}
