<?php

namespace Tests;

use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Redis;
use Spatie\Permission\PermissionRegistrar;
use Tests\Support\RedisFake;

abstract class TestCase extends BaseTestCase
{
    protected bool $seed = true;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    protected function setUp(): void
    {
        parent::setUp();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        // Semua store cache mengarah ke array selama pengujian, jadi flush()
        // di sini cukup menyentuh memori. Sebelumnya baris ini memanggil
        // store('redis') secara eksplisit dan itu membuka koneksi ke Redis
        // sungguhan, yang gagal di CI (tidak ada service Redis di sana).
        Cache::flush();

        // Layanan WhatsApp memakai facade Redis langsung, di luar lapisan cache.
        // Tanpa pengganti ini state seperti circuit breaker bocor antar test dan
        // menulis ke Redis milik lingkungan lain.
        Redis::swap(new RedisFake);
    }

    /**
     * Hard stop before RefreshDatabase / cache flush can touch real data.
     *
     * Runs right after the app container is built but before setUpTraits()
     * fires RefreshDatabase's migrate-fresh. Cached config
     * (bootstrap/cache/config.php) bypasses phpunit.xml's env overrides
     * entirely, so a stale container image can silently point tests at the
     * real Postgres/Redis instead of the isolated sqlite :memory: connection.
     * This already truncated production data once.
     */
    protected function refreshApplication(): void
    {
        parent::refreshApplication();

        $connection = config('database.default');
        $database = config("database.connections.{$connection}.database");

        if ($connection !== 'sqlite' || $database !== ':memory:') {
            fwrite(STDERR, "\n\n!! REFUSING TO RUN TESTS !!\n"
                ."database.default = '{$connection}', database = '{$database}'\n"
                ."Expected sqlite ':memory:' (see phpunit.xml). This likely means "
                ."bootstrap/cache/config.php is cached and ignoring phpunit.xml's env "
                ."overrides. Run `php artisan config:clear` before testing.\n\n");
            exit(1);
        }
    }

    // Called by RefreshDatabase after each DB refresh + seed
    protected function afterRefreshingDatabase()
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
