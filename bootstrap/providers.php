<?php

use App\Providers\AppServiceProvider;
use App\Providers\Filament\AdminPanelProvider;
use App\Providers\Filament\UnitPanelProvider;
use App\Providers\HorizonServiceProvider;

// TelescopeServiceProvider sengaja TIDAK di sini: Telescope ada di require-dev,
// jadi tidak terpasang di image production (`composer install --no-dev`).
// Mendaftarkannya di berkas ini membuat boot produksi gagal total.
// AppServiceProvider::registerTelescope() yang mendaftarkannya, dijaga class_exists().
return [
    AppServiceProvider::class,
    AdminPanelProvider::class,
    UnitPanelProvider::class,
    HorizonServiceProvider::class,
];
