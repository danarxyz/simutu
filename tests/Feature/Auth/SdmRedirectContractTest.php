<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Services\SdmDirectory;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Kontrak dengan portal SDM: `redirect_uri` dicocokkan PERSIS dengan
 * SDM_API_CLIENTS di server SDM, dan di produksi hanya callback login
 * (`/auth/sdm/callback`) yang terdaftar. Konfirmasi TTD pernah mengirim
 * `/auth/sdm/signature/callback`, tidak terdaftar, sehingga setiap TTD
 * Verifikator dengan akun SDM berakhir "400 Bad Request" di portal.
 *
 * Alamat baru boleh dikirim ke SDM hanya setelah didaftarkan di sana dan
 * ditambahkan ke daftar di bawah beserta catatan deploy-nya.
 */
class SdmRedirectContractTest extends TestCase
{
    private const REGISTERED_AT_SDM = ['/auth/sdm/callback'];

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.sdm.url' => 'http://sdm.test',
            'services.sdm.public_url' => 'https://sdm.primamedika.com',
            'services.sdm.client_key' => 'test-key',
            'services.sdm.client_name' => 'simutu',
        ]);
    }

    public function test_every_url_sent_to_sdm_uses_only_a_registered_redirect_uri(): void
    {
        $sdm = app(SdmDirectory::class);
        mt_srand(20261216);

        for ($i = 0; $i < 200; $i++) {
            $state = Str::random(mt_rand(1, 3) === 1 ? 100 : 40);
            $hint = Str::random(mt_rand(1, 30));
            $urls = [
                'authorize' => $sdm->authorizeUrl($state, $hint),
                'authorize tanpa hint' => $sdm->authorizeUrl($state),
                'reauthenticate' => $sdm->reauthenticationUrl($state, $hint),
            ];

            foreach ($urls as $name => $url) {
                parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
                $path = (string) parse_url((string) $query['redirect_uri'], PHP_URL_PATH);

                $this->assertContains($path, self::REGISTERED_AT_SDM, "$name memakai alamat kembali yang tidak terdaftar di SDM: ".$query['redirect_uri']);
                $this->assertSame($sdm->callbackUrl(), $query['redirect_uri'], $name);
                $this->assertNull(parse_url((string) $query['redirect_uri'], PHP_URL_QUERY), $name.' tidak boleh membawa query');
            }
        }
    }

    public function test_state_and_hint_always_satisfy_the_rules_sdm_enforces(): void
    {
        for ($i = 0; $i < 200; $i++) {
            $state = Str::random(40);

            // Aturan state SDM: /^[A-Za-z0-9_-]{20,100}$/
            $this->assertMatchesRegularExpression('/^[A-Za-z0-9_-]{20,100}$/', $state);
        }

        $this->assertTrue(SdmDirectory::isValidLoginHint('budi.s-1_x'));
        $this->assertFalse(SdmDirectory::isValidLoginHint('budi s'));
        $this->assertFalse(SdmDirectory::isValidLoginHint(str_repeat('a', 101)));
        $this->assertFalse(SdmDirectory::isValidLoginHint("budi\n"));
    }
}
