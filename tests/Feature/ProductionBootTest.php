<?php

namespace Tests\Feature;

use ReflectionClass;
use Tests\TestCase;

/**
 * Menjaga agar image production tetap bisa boot.
 *
 * Image production dibangun dengan `composer install --no-dev`, jadi paket di
 * require-dev TIDAK ada di sana. Kalau bootstrap/providers.php mencantumkan
 * provider yang bergantung pada salah satunya, Laravel gagal mendaftarkannya,
 * lalu membatalkan SELURUH pendaftaran provider. Yang muncul di log bukan nama
 * paket yang hilang, melainkan "Target class [auth] does not exist" — korban
 * pertama dari container yang kosong.
 *
 * Kegagalan ini tidak akan pernah terlihat di lokal, karena di lokal paket dev
 * terpasang. Pernah membuat deploy produksi pertama restart loop.
 */
class ProductionBootTest extends TestCase
{
    public function test_no_bootstrapped_provider_depends_on_a_dev_only_package(): void
    {
        $composer = json_decode((string) file_get_contents(base_path('composer.json')), true);
        $devPackages = array_keys($composer['require-dev'] ?? []);

        $this->assertNotEmpty($devPackages, 'composer.json tidak punya require-dev; test ini kehilangan maknanya.');

        foreach (require base_path('bootstrap/providers.php') as $provider) {
            foreach ($this->ancestorFilesOf($provider) as $file) {
                foreach ($devPackages as $package) {
                    $this->assertStringNotContainsString(
                        "/vendor/{$package}/",
                        $file,
                        "Provider {$provider} bergantung pada paket require-dev '{$package}'. "
                        .'Image production dibangun --no-dev, jadi ini membuat boot gagal total. '
                        .'Daftarkan lewat AppServiceProvider dengan penjaga class_exists().'
                    );
                }
            }
        }
    }

    /**
     * Berkas milik provider itu sendiri dan seluruh kelas induknya.
     *
     * Induknya yang penting: TelescopeServiceProvider milik aplikasi berada di
     * app/, terlihat aman, tapi mewarisi kelas dari paket dev.
     *
     * @return array<int, string>
     */
    private function ancestorFilesOf(string $provider): array
    {
        $files = [];

        for ($class = new ReflectionClass($provider); $class !== false; $class = $class->getParentClass()) {
            if ($file = $class->getFileName()) {
                $files[] = str_replace('\\', '/', $file);
            }
        }

        return $files;
    }
}
