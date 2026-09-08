<?php

namespace Tests\Feature;

use App\Providers\AppServiceProvider;
use Illuminate\Http\Request;
use ReflectionMethod;
use Tests\TestCase;

/**
 * Menjaga agar aset dirujuk dengan skema yang benar-benar dipakai klien.
 *
 * TLS diterminasi di Cloudflare Tunnel dan diteruskan ke nginx sebagai HTTP
 * polos. Middleware TrustProxies yang menerjemahkannya kembali baru berjalan
 * SETELAH seluruh service provider selesai, sedangkan asal aset dikunci di
 * register(). Tanpa membaca X-Forwarded-Proto sendiri, seluruh aset dirujuk
 * sebagai http:// di halaman yang dimuat lewat https://.
 *
 * Akibatnya tidak terlihat seperti masalah skema sama sekali: CSP
 * `script-src 'self'` mencocokkan skema juga, jadi semua skrip Filament
 * diblokir. Dropdown tampil kosong dan tidak bisa dibuka, dan service worker
 * gagal didaftarkan karena origin-nya dianggap berbeda.
 */
class AssetOriginBehindProxyTest extends TestCase
{
    private function originFor(Request $request): string
    {
        $this->app->instance('request', $request);

        $method = new ReflectionMethod(AppServiceProvider::class, 'requestOrigin');

        return $method->invoke(new AppServiceProvider($this->app));
    }

    public function test_uses_https_when_the_proxy_reports_https(): void
    {
        $origin = $this->originFor(Request::create(
            'http://simutu.primamedika.com/admin',
            server: ['HTTP_X_FORWARDED_PROTO' => 'https'],
        ));

        $this->assertSame('https://simutu.primamedika.com', $origin);
    }

    public function test_keeps_http_when_accessed_directly_without_tls(): void
    {
        // Akses lewat IP dan port, mis. saat pengujian di dalam jaringan.
        // Memaksa https di sini justru membuat aset gagal dimuat.
        $origin = $this->originFor(Request::create('http://192.168.150.12:8014/admin'));

        $this->assertSame('http://192.168.150.12:8014', $origin);
    }

    public function test_takes_the_client_scheme_when_several_proxies_are_chained(): void
    {
        // Rantai proxy menambahkan nilainya masing-masing; yang berlaku adalah
        // yang pertama, yaitu skema yang dipakai klien.
        $origin = $this->originFor(Request::create(
            'http://simutu.primamedika.com/admin',
            server: ['HTTP_X_FORWARDED_PROTO' => 'https, http'],
        ));

        $this->assertSame('https://simutu.primamedika.com', $origin);
    }

    public function test_ignores_a_nonsense_scheme_from_the_header(): void
    {
        $origin = $this->originFor(Request::create(
            'http://simutu.primamedika.com/admin',
            server: ['HTTP_X_FORWARDED_PROTO' => 'javascript'],
        ));

        $this->assertSame('http://simutu.primamedika.com', $origin);
    }
}
