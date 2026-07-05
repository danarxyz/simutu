<?php

namespace App\Filament\Unit\Pages;

use Illuminate\Support\Facades\Auth;

class Dashboard extends \Filament\Pages\Dashboard
{
    public function mount(): void
    {
        if (Auth::user()->hasRole('pengisi_data_unit')) {
            $this->redirect(InputHarian::getUrl());
        }
    }

    public static function shouldRegisterNavigation(): bool
    {
        return ! (Auth::user()?->hasRole('pengisi_data_unit') ?? false);
    }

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
        return $unit ? "{$unit->code}, {$unit->name}" : null;
    }
}
