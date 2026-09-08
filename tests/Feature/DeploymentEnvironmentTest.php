<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Overlay produksi tidak boleh mengunci APP_ENV.
 *
 * `environment:` di compose MENIMPA nilai di .env. Ketika
 * docker-compose.staging.yml memaksa APP_ENV=staging, menyetel
 * APP_ENV=production di .env tidak berpengaruh sama sekali — knob yang tampak
 * berfungsi padahal diam.
 *
 * Yang hilang karenanya tidak kentara sampai terjadi sesuatu:
 *
 *   - DB::prohibitDestructiveCommands() tidak aktif, sehingga migrate:fresh,
 *     migrate:reset, dan db:wipe tetap bisa jalan di data produksi
 *   - KeyGenerateCommand::prohibit() tidak aktif; APP_KEY baru membuat seluruh
 *     data terenkripsi dan sesi tidak terbaca
 *   - Worker::$stopOnLostConnection tetap true, sehingga worker mati saat Redis
 *     putus sesaat
 *   - entrypoint melewati config:cache, route:cache, view:cache, dan
 *     filament:optimize, sehingga setiap request lebih lambat
 */
class DeploymentEnvironmentTest extends TestCase
{
    public function test_production_overlay_does_not_pin_app_env(): void
    {
        $overlay = (string) file_get_contents(base_path('docker-compose.staging.yml'));

        // Baris komentar dibuang dulu — berkas itu menjelaskan justru kenapa
        // APP_ENV tidak boleh dikunci, dan penjelasannya menyebut nilai literal.
        $config = implode("\n", array_filter(
            preg_split('/\R/', $overlay) ?: [],
            static fn (string $line): bool => ! str_starts_with(ltrim($line), '#'),
        ));

        preg_match_all('/APP_ENV[=:]\s*(\S+)/', $config, $matches);

        // Nilai yang berasal dari .env (${APP_ENV...}) tidak masalah; yang
        // dilarang adalah nilai literal, karena itulah yang menimpa .env.
        $pinned = array_values(array_filter(
            $matches[1],
            static fn (string $value): bool => ! str_starts_with($value, '${'),
        ));

        $this->assertSame(
            [],
            $pinned,
            'docker-compose.staging.yml mengunci APP_ENV ke nilai literal ('.implode(', ', $pinned).'). '
            .'Nilai itu menimpa .env, sehingga APP_ENV=production di .env tidak akan pernah berlaku dan '
            .'seluruh pengaman produksi tetap mati. Biarkan compose dasar yang membacanya dari .env.'
        );
    }

    public function test_base_compose_reads_app_env_from_the_environment(): void
    {
        // Kalau baris ini hilang, container tidak mendapat APP_ENV sama sekali
        // dan Laravel jatuh ke default-nya.
        $base = (string) file_get_contents(base_path('docker-compose.yml'));

        $this->assertStringContainsString(
            'APP_ENV=${APP_ENV:-local}',
            $base,
            'docker-compose.yml tidak lagi meneruskan APP_ENV dari .env ke container.'
        );
    }
}
