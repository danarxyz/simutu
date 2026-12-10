<?php

namespace App\Filament\Admin;

use App\Filament\Admin\Pages\LaporanRS\LaporanImpRs;
use App\Filament\Admin\Pages\LaporanRS\LaporanImpUnit;
use App\Filament\Admin\Pages\LaporanRS\LaporanInm;
use App\Filament\Admin\Pages\LaporanUnit;

/**
 * Empat jenis laporan admin yang tampil sebagai satu menu "Laporan" di sidebar
 * dan sebagai tab di dalam halamannya. Alamat tiap halaman tidak berubah.
 */
final class LaporanTabs
{
    /**
     * @return list<array{0: class-string, 1: string}>
     */
    public static function all(): array
    {
        return [
            [LaporanInm::class, 'INM'],
            [LaporanImpRs::class, 'IMP RS'],
            [LaporanImpUnit::class, 'IMP Unit'],
            [LaporanUnit::class, 'Per unit'],
        ];
    }

    /**
     * Hanya tab yang boleh dibuka pengguna ini.
     *
     * @return list<array{0: class-string, 1: string}>
     */
    public static function accessible(): array
    {
        return array_values(array_filter(self::all(), fn (array $tab): bool => $tab[0]::canAccess()));
    }

    /** Halaman pertama yang boleh dibuka; hanya halaman ini yang mendaftarkan menu sidebar. */
    public static function owner(): ?string
    {
        return self::accessible()[0][0] ?? null;
    }

    /**
     * Nama rute semua halaman, supaya menu "Laporan" tetap menyala di tiap tab.
     *
     * @return list<string>
     */
    public static function routeNames(): array
    {
        return array_map(fn (array $tab): string => $tab[0]::getRouteName(), self::all());
    }
}
