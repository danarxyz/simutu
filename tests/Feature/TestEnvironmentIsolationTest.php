<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Aplikasi mengirim WA lewat antrean dan memakai Redis untuk cache serta sesi.
 * Test tidak boleh menyentuh satu pun yang nyata, apa pun isi environment proses.
 */
class TestEnvironmentIsolationTest extends TestCase
{
    public function test_antrean_dan_sesi_bukan_redis(): void
    {
        $this->assertContains(config('queue.default'), ['sync', 'null']);
        $this->assertSame('array', config('session.driver'));
        $this->assertSame('array', config('cache.stores.'.config('cache.default').'.driver'));
        $this->assertSame('array', config('cache.stores.redis.driver'));
    }

    /**
     * Laravel membaca $_SERVER lebih dulu daripada <env>, dan PHPUnit tidak menimpa
     * variabel yang sudah ada tanpa force. Ketiga nilai harus dipaksa lewat keduanya.
     */
    public function test_phpunit_xml_memaksa_cache_antrean_dan_sesi(): void
    {
        $xml = simplexml_load_file(base_path('phpunit.xml'));
        $php = $xml->php;

        foreach (['CACHE_STORE', 'QUEUE_CONNECTION', 'SESSION_DRIVER'] as $name) {
            $env = $php->xpath("env[@name='{$name}']")[0] ?? null;
            $server = $php->xpath("server[@name='{$name}']")[0] ?? null;

            $this->assertNotNull($env, "{$name} belum diatur di <env>");
            $this->assertSame('true', (string) $env['force'], "{$name} di <env> harus force=\"true\"");
            $this->assertNotNull($server, "{$name} belum diatur di <server>");
            $this->assertSame((string) $env['value'], (string) $server['value'], "{$name} di <server> harus sama dengan <env>");
        }
    }
}
