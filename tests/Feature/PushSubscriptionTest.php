<?php

namespace Tests\Feature;

use App\Models\PushSubscription;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PushSubscriptionTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    protected function setUp(): void
    {
        parent::setUp();

        // CSRF tetap aktif di aplikasi; push.js mengirim X-CSRF-TOKEN. Di sini
        // dimatikan supaya yang diuji otorisasinya, bukan tokennya.
        $this->withoutMiddleware(PreventRequestForgery::class);
    }

    /** @return array<string, mixed> */
    private function payload(string $endpoint = 'https://fcm.googleapis.com/fcm/send/abc'): array
    {
        return [
            'endpoint' => $endpoint,
            'keys' => ['p256dh' => 'kunciPublik-123_abc', 'auth' => 'kunciAuth-456_def'],
        ];
    }

    public function test_tamu_tidak_bisa_mendaftarkan_langganan(): void
    {
        $this->postJson('/push/subscribe', $this->payload())->assertUnauthorized();
    }

    public function test_pengguna_login_bisa_mendaftarkan_langganan(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->postJson('/push/subscribe', $this->payload())
            ->assertOk()
            ->assertJson(['ok' => true]);

        $this->assertDatabaseHas('push_subscriptions', [
            'user_id' => $user->id,
            'endpoint' => 'https://fcm.googleapis.com/fcm/send/abc',
        ]);
    }

    public function test_endpoint_sama_tidak_digandakan(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->postJson('/push/subscribe', $this->payload())->assertOk();
        $this->actingAs($user)->postJson('/push/subscribe', $this->payload())->assertOk();

        $this->assertSame(1, PushSubscription::count());
    }

    /** Perangkat yang berpindah tangan harus ikut pindah pemilik, bukan menggandakan baris. */
    public function test_endpoint_berpindah_ke_pemilik_baru(): void
    {
        $lama = User::factory()->create();
        $baru = User::factory()->create();

        $this->actingAs($lama)->postJson('/push/subscribe', $this->payload())->assertOk();
        $this->actingAs($baru)->postJson('/push/subscribe', $this->payload())->assertOk();

        $this->assertSame(1, PushSubscription::count());
        $this->assertSame($baru->id, PushSubscription::first()->user_id);
    }

    public function test_pengguna_hanya_bisa_menghapus_langganannya_sendiri(): void
    {
        $pemilik = User::factory()->create();
        $penyusup = User::factory()->create();

        $this->actingAs($pemilik)->postJson('/push/subscribe', $this->payload())->assertOk();

        $this->actingAs($penyusup)
            ->postJson('/push/unsubscribe', ['endpoint' => 'https://fcm.googleapis.com/fcm/send/abc'])
            ->assertOk();

        $this->assertSame(1, PushSubscription::count());

        $this->actingAs($pemilik)
            ->postJson('/push/unsubscribe', ['endpoint' => 'https://fcm.googleapis.com/fcm/send/abc'])
            ->assertOk();

        $this->assertSame(0, PushSubscription::count());
    }

    public function test_endpoint_wajib_berupa_url(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->postJson('/push/subscribe', ['endpoint' => 'bukan-url', 'keys' => ['p256dh' => 'a', 'auth' => 'b']])
            ->assertJsonValidationErrors('endpoint');
    }

    /**
     * Tanpa daftar host yang diizinkan, endpoint ini adalah SSRF: pengguna yang sudah
     * login bisa menyimpan alamat internal apa pun, lalu setiap pengingat memaksa
     * server mengirim permintaan ke sana.
     *
     * @return array<int, array<int, string>>
     */
    public static function alamatBerbahaya(): array
    {
        return [
            'metadata cloud' => ['https://169.254.169.254/latest/meta-data/'],
            'layanan docker' => ['https://simutu_app/admin'],
            'localhost' => ['https://127.0.0.1:8080/x'],
            'jaringan internal' => ['https://192.168.1.1/'],
            'domain penyerang' => ['https://penyerang.example.com/kumpul'],
            'http polos' => ['http://fcm.googleapis.com/fcm/send/abc'],
            'subdomain palsu' => ['https://fcm.googleapis.com.penyerang.test/x'],
        ];
    }

    #[DataProvider('alamatBerbahaya')]
    public function test_endpoint_di_luar_layanan_push_ditolak(string $endpoint): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->postJson('/push/subscribe', $this->payload($endpoint))
            ->assertJsonValidationErrors('endpoint');

        $this->assertSame(0, PushSubscription::count());
    }

    /** @return array<int, array<int, string>> */
    public static function alamatSah(): array
    {
        return [
            'chrome' => ['https://fcm.googleapis.com/fcm/send/abc'],
            'firefox' => ['https://updates.push.services.mozilla.com/wpush/v2/abc'],
            'safari' => ['https://web.push.apple.com/abc'],
            'edge lawas' => ['https://par02p.notify.windows.com/w/?token=abc'],
        ];
    }

    #[DataProvider('alamatSah')]
    public function test_endpoint_layanan_push_resmi_diterima(string $endpoint): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->postJson('/push/subscribe', $this->payload($endpoint))
            ->assertOk();

        $this->assertSame(1, PushSubscription::count());
    }

    public function test_kunci_dengan_karakter_aneh_ditolak(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->postJson('/push/subscribe', [
                'endpoint' => 'https://fcm.googleapis.com/fcm/send/abc',
                'keys' => ['p256dh' => '<script>alert(1)</script>', 'auth' => 'ok'],
            ])
            ->assertJsonValidationErrors('keys.p256dh');
    }

    /** Satu akun keliling perangkat tidak boleh menumpuk langganan tanpa batas. */
    public function test_perangkat_lama_dipangkas_saat_melewati_batas(): void
    {
        $user = User::factory()->create();

        foreach (range(1, PushSubscription::MAX_DEVICES_PER_USER + 3) as $i) {
            $this->actingAs($user)
                ->postJson('/push/subscribe', $this->payload("https://fcm.googleapis.com/fcm/send/dev{$i}"))
                ->assertOk();
        }

        $this->assertSame(PushSubscription::MAX_DEVICES_PER_USER, PushSubscription::count());
    }

    /** Kunci enkripsi tidak boleh bocor lewat serialisasi model. */
    public function test_kunci_tidak_ikut_terserialisasi(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->postJson('/push/subscribe', $this->payload())->assertOk();

        $array = PushSubscription::first()->toArray();

        $this->assertArrayNotHasKey('p256dh', $array);
        $this->assertArrayNotHasKey('auth', $array);
        $this->assertArrayNotHasKey('endpoint', $array);
    }

    /**
     * Tombol matikan notifikasi memanggil disable() lewat event ini. Kalau pemasangan
     * event-nya lepas, tombolnya jadi tombol buntu tanpa pesan error apa pun.
     */
    public function test_halaman_profil_menampilkan_kendali_notifikasi(): void
    {
        config()->set('services.webpush.public_key', 'kunci-uji');
        Filament::setCurrentPanel(Filament::getPanel('unit'));

        $user = User::factory()->create();
        $user->assignRole('pengisi_data_unit');

        $this->actingAs($user)
            ->get('/unit/profile')
            ->assertOk()
            ->assertSee('Notifikasi Aplikasi')
            ->assertSee('simutu-push-disable', false)
            ->assertSee('simutu-push-enable', false);
    }

    public function test_kendali_notifikasi_disembunyikan_tanpa_kunci_vapid(): void
    {
        config()->set('services.webpush.public_key', null);
        Filament::setCurrentPanel(Filament::getPanel('unit'));

        $user = User::factory()->create();
        $user->assignRole('pengisi_data_unit');

        $this->actingAs($user)
            ->get('/unit/profile')
            ->assertOk()
            ->assertDontSee('Notifikasi Aplikasi');
    }
}
