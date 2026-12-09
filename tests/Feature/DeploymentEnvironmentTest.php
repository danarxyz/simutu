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

    public function test_entrypoint_caches_for_production_and_staging_only(): void
    {
        $entrypoint = (string) file_get_contents(base_path('docker/entrypoint.sh'));

        $this->assertStringContainsString(
            'if [ "$APP_ENV" = "production" ] || [ "$APP_ENV" = "staging" ]; then',
            $entrypoint
        );
    }

    public function test_production_image_installs_the_php_fpm_pool_after_the_defaults(): void
    {
        // php-fpm.d dibaca berurutan abjad: nama berkas harus sesudah www.conf
        // dan zz-docker.conf bawaan image, kalau tidak max_children tetap 5.
        $dockerfile = (string) file_get_contents(base_path('Dockerfile'));
        $production = (string) strstr($dockerfile, 'AS production');

        $this->assertStringContainsString(
            'COPY docker/php-fpm/zz-simutu-pool.conf /usr/local/etc/php-fpm.d/zz-simutu-pool.conf',
            $production
        );
        $this->assertGreaterThan(0, strcmp('zz-simutu-pool.conf', 'zz-docker.conf'));

        $pool = parse_ini_file(base_path('docker/php-fpm/zz-simutu-pool.conf'), true, INI_SCANNER_RAW);

        $this->assertSame([
            'pm' => 'dynamic',
            'pm.max_children' => '20',
            'pm.start_servers' => '4',
            'pm.min_spare_servers' => '4',
            'pm.max_spare_servers' => '8',
            'pm.max_requests' => '500',
        ], $pool['www'] ?? null);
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
