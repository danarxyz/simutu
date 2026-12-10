<?php

namespace App\Filament\Admin\Concerns;

use App\Filament\Admin\LaporanTabs;

/**
 * Dipakai keempat halaman laporan admin: hanya satu menu "Laporan" di sidebar
 * (didaftarkan oleh halaman pertama yang boleh dibuka), jenis lainnya lewat tab.
 */
trait InLaporanMenu
{
    public static function shouldRegisterNavigation(): bool
    {
        return LaporanTabs::owner() === static::class;
    }

    public static function getNavigationLabel(): string
    {
        return 'Laporan mutu';
    }

    /** @return string|array<string> */
    public static function getNavigationItemActiveRoutePattern(): string|array
    {
        return LaporanTabs::routeNames();
    }
}
