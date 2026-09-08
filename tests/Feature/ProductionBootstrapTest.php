<?php

namespace Tests\Feature;

use App\Providers\AppServiceProvider;
use Illuminate\Foundation\Console\KeyGenerateCommand;
use Illuminate\Queue\Worker;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Menjalankan blok `if ($this->app->isProduction())` di AppServiceProvider.
 *
 * Blok itu tidak pernah dieksekusi test maupun mesin pengembangan, dan deploy
 * pun memakai APP_ENV=staging — sehingga baris di dalamnya tidak pernah
 * dijalankan sekali pun sejak ditulis. Salah satunya memanggil
 * CacheClearCommand::prohibit(), method yang tidak ada: hanya command yang
 * memakai trait Illuminate\Console\Prohibitable yang memilikinya.
 *
 * Begitu APP_ENV benar-benar disetel production, BadMethodCallException itu
 * menggagalkan boot seluruh aplikasi. Container restart loop dan setiap halaman
 * membalas HTTP 502 — pada deploy pertama yang seharusnya justru menambah
 * pengaman.
 */
class ProductionBootstrapTest extends TestCase
{
    protected function tearDown(): void
    {
        // Statik ini bocor antar test. DB::prohibitDestructiveCommands() yang
        // dibiarkan aktif akan memblokir migrate:fresh milik RefreshDatabase,
        // sehingga test setelahnya gagal dengan sebab yang sama sekali tidak
        // berhubungan.
        DB::prohibitDestructiveCommands(false);
        KeyGenerateCommand::prohibit(false);
        Worker::$stopOnLostConnection = true;

        parent::tearDown();
    }

    public function test_provider_boots_cleanly_in_production(): void
    {
        $this->app->detectEnvironment(fn () => 'production');

        $this->assertTrue($this->app->isProduction(), 'Environment gagal disetel ke production.');

        // Kalau ada method atau properti yang tidak ada, baris ini melempar —
        // dan itulah yang terjadi di produksi, hanya saja terlihat sebagai
        // restart loop dan HTTP 502.
        (new AppServiceProvider($this->app))->boot();

        $this->assertTrue(true, 'AppServiceProvider berhasil boot sebagai production.');
    }

    public function test_destructive_database_commands_are_blocked_in_production(): void
    {
        $this->app->detectEnvironment(fn () => 'production');

        (new AppServiceProvider($this->app))->boot();

        // Inti pengamannya: db:wipe dan migrate:fresh tidak boleh bisa jalan di
        // data produksi, bahkan dengan --force.
        //
        // Command yang diblokir tidak melempar exception; ia memperingatkan lalu
        // mengembalikan exit code gagal (lihat trait Illuminate\Console\Prohibitable
        // dan WipeCommand::handle()). Yang diperiksa adalah keduanya, supaya
        // "gagal karena diblokir" tidak tertukar dengan "gagal karena sebab lain".
        $this->artisan('db:wipe', ['--force' => true])
            ->expectsOutputToContain('prohibited from running')
            ->assertFailed();
    }

    public function test_destructive_commands_are_allowed_outside_production(): void
    {
        // Sisi sebaliknya. Tanpa ini, pengaman yang tidak sengaja menyala di
        // lokal akan melumpuhkan migrate:fresh tanpa ada yang menyadarinya.
        $this->assertFalse($this->app->isProduction());

        (new AppServiceProvider($this->app))->boot();

        $this->artisan('db:wipe', ['--force' => true])->assertSuccessful();
    }
}
