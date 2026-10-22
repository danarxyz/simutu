<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Filament\Pages\Auth\Login;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

class SdmLoginTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.sdm.url' => 'http://sdm.test',
            'services.sdm.public_url' => 'http://sdm.public.test',
            'services.sdm.client_key' => 'test-key',
            'services.sdm.client_name' => 'simutu',
        ]);
    }

    public function test_redirect_sends_employee_to_sdm_login_page(): void
    {
        $response = $this->get(route('sdm.redirect'));

        // Browser diarahkan ke alamat publik SDM, bukan nama container yang
        // hanya bisa diresolusi antar container.
        $response->assertRedirectContains('http://sdm.public.test/sso/authorize');
        $response->assertRedirectContains('client=simutu');
        $response->assertRedirectContains(urlencode(route('sdm.callback')));

        $this->assertNotEmpty(session('sdm.state'));
    }

    public function test_redirect_is_unavailable_when_sso_not_configured(): void
    {
        config(['services.sdm.client_key' => '']);

        $this->get(route('sdm.redirect'))->assertStatus(503);
    }

    public function test_linked_user_is_logged_in_and_lands_on_its_panel(): void
    {
        $user = $this->linkedUser(321, 'pengisi_data_unit');

        $this->fakeExchange($this->profile(['id' => 321]));

        $this->withState('abc123')
            ->get(route('sdm.callback', ['code' => $this->code(), 'state' => 'abc123']))
            ->assertRedirect('/unit');

        $this->assertAuthenticatedAs($user);
        $this->assertNotNull($user->fresh()->last_login_at);
    }

    public function test_admin_lands_on_admin_panel(): void
    {
        $this->linkedUser(322, 'admin');
        $this->fakeExchange($this->profile(['id' => 322]));

        $this->withState('s')
            ->get(route('sdm.callback', ['code' => $this->code(), 'state' => 's']))
            ->assertRedirect('/admin');
    }

    public function test_employee_without_simutu_account_gets_explanation_page(): void
    {
        $this->fakeExchange($this->profile(['id' => 999, 'name' => 'Budi Santoso']));

        $this->withState('s')
            ->get(route('sdm.callback', ['code' => $this->code(), 'state' => 's']))
            ->assertRedirect(route('sdm.no-access'));

        // Lolos SSO bukan berarti berhak masuk SIMUTU.
        $this->assertGuest();
        $this->assertDatabaseCount('users', 0);

        // Halaman penjelasan, bukan error mentah atau pesan "password salah".
        $page = $this->get(route('sdm.no-access'));
        $page->assertOk();
        $page->assertSee('Budi Santoso');
        $page->assertSee('belum ditautkan ke akun SIMUTU', escape: false);
    }

    public function test_no_access_page_redirects_to_login_without_pending_profile(): void
    {
        $this->get(route('sdm.no-access'))->assertRedirect('/login');
    }

    public function test_inactive_simutu_account_is_refused(): void
    {
        $user = $this->linkedUser(323, 'pengisi_data_unit');
        $user->update(['is_active' => false]);

        $this->fakeExchange($this->profile(['id' => 323]));

        $this->withState('s')
            ->get(route('sdm.callback', ['code' => $this->code(), 'state' => 's']))
            ->assertRedirect('/login');

        $this->assertGuest();
    }

    public function test_hard_locked_account_is_refused(): void
    {
        $user = $this->linkedUser(324, 'pengisi_data_unit');
        $user->forceFill(['lock_type' => 'hard', 'locked_at' => now()])->save();

        $this->fakeExchange($this->profile(['id' => 324]));

        $this->withState('s')
            ->get(route('sdm.callback', ['code' => $this->code(), 'state' => 's']))
            ->assertRedirect('/login');

        $this->assertGuest();
    }

    public function test_mismatched_state_is_rejected_before_calling_sdm(): void
    {
        Http::fake();

        $this->linkedUser(325, 'admin');

        $this->withState('yang-benar')
            ->get(route('sdm.callback', ['code' => $this->code(), 'state' => 'punya-penyerang']))
            ->assertRedirect('/login');

        $this->assertGuest();
        Http::assertNothingSent();
    }

    public function test_state_is_single_use(): void
    {
        $this->linkedUser(326, 'admin');
        $this->fakeExchange($this->profile(['id' => 326]));

        $this->withState('sekali');

        $this->get(route('sdm.callback', ['code' => $this->code(), 'state' => 'sekali']))
            ->assertRedirect('/admin');

        $this->withoutMiddleware(PreventRequestForgery::class)
            ->post(route('filament.admin.auth.logout'));

        // State sudah dikonsumsi, jadi kode yang sama tidak bisa diputar ulang.
        $this->get(route('sdm.callback', ['code' => $this->code(), 'state' => 'sekali']))
            ->assertRedirect('/login');
    }

    public function test_sdm_unreachable_sends_employee_back_to_login(): void
    {
        $this->linkedUser(327, 'admin');

        Http::fake(fn () => throw new ConnectionException('SDM mati'));

        $this->withState('s')
            ->get(route('sdm.callback', ['code' => $this->code(), 'state' => 's']))
            ->assertRedirect('/login');

        $this->assertGuest();
    }

    public function test_logout_ends_the_sdm_session_too(): void
    {
        $user = $this->linkedUser(328, 'admin');

        // Tanpa langkah ini sesi portal masih hidup: menekan "Masuk dengan akun
        // karyawan" langsung masuk lagi tanpa password.
        $this->actingAs($user)
            ->withoutMiddleware(PreventRequestForgery::class)
            ->post(route('filament.admin.auth.logout'))
            ->assertRedirectContains('http://sdm.public.test/sso/logout');
    }

    public function test_login_page_goes_straight_to_sdm(): void
    {
        // Tidak ada layar perantara: akun SIMUTU adalah pegawai SDM yang sudah
        // didaftarkan, jadi menyodorkan pilihan hanya menyuruh orang memilih
        // yang bukan miliknya.
        $this->get('/login')->assertRedirect(route('sdm.redirect'));
    }

    public function test_login_form_still_shows_when_sso_is_off(): void
    {
        config(['services.sdm.client_key' => '']);

        $this->get('/login')
            ->assertOk()
            ->assertDontSee('Masuk dengan akun karyawan');
    }

    public function test_local_query_reveals_the_password_form(): void
    {
        // Jalan keluar untuk akun yang tidak ada di SDM. Tanpa ini, SDM yang
        // mati berarti tidak ada seorang pun bisa masuk.
        $this->get('/login?lokal=1')
            ->assertOk()
            ->assertSee('Masuk dengan akun karyawan');
    }

    public function test_failed_sso_shows_its_message_instead_of_bouncing_back(): void
    {
        // Memantulkan ke SDM lagi hanya menghasilkan putaran redirect tanpa
        // ujung, dan pesan kegagalannya tidak pernah terbaca.
        $this->linkedUser(329, 'admin');

        Http::fake(fn () => throw new ConnectionException('SDM mati'));

        $this->withState('s')
            ->get(route('sdm.callback', ['code' => $this->code(), 'state' => 's']))
            ->assertRedirect('/login');

        $this->followingRedirects()
            ->withState('s')
            ->get(route('sdm.callback', ['code' => $this->code(), 'state' => 's']))
            ->assertOk()
            ->assertSee('Login lewat SSO karyawan gagal');
    }

    public function test_linked_account_can_still_log_in_with_its_password(): void
    {
        // Menautkan akun ke SDM tidak mencabut passwordnya. Akun yang dibuat
        // sebelum SSO ada tetap punya password yang penggunanya tahu, dan
        // menolaknya berarti admin kehilangan jalan masuk untuk menautkan
        // orang lain.
        $user = $this->linkedUser(330, 'admin');
        $user->forceFill(['password' => Hash::make('rahasia123')])->save();

        $this->localLoginForm()
            ->set('data.username', $user->username)
            ->set('data.password', 'rahasia123')
            ->call('authenticate')
            ->assertHasNoErrors();

        $this->assertAuthenticatedAs($user);
    }

    public function test_unlinked_account_can_still_log_in_with_password(): void
    {
        $user = User::factory()->create(['password' => Hash::make('rahasia123')]);
        $user->syncRoles(['admin']);

        $this->localLoginForm()
            ->set('data.username', $user->username)
            ->set('data.password', 'rahasia123')
            ->call('authenticate')
            ->assertHasNoErrors();

        $this->assertAuthenticatedAs($user);
    }

    public function test_linking_an_account_does_not_disturb_its_password_state(): void
    {
        // Tautan SDM dan password SIMUTU hidup berdampingan: satu akun bisa
        // masuk lewat keduanya. Menautkan tidak boleh diam-diam mengubah status
        // password, dan tidak boleh pula mencabutnya.
        $user = $this->linkedUser(331, 'admin');
        $user->forceFill(['password_change_required' => true])->save();

        $this->assertTrue($user->fresh()->requiresPasswordChange());
    }

    /**
     * Form username + password hanya ada di jalur `?lokal=1`; tanpa itu
     * mount() memantulkan ke SDM dan komponennya tidak pernah dirender.
     */
    private function localLoginForm(): Testable
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        return Livewire::withQueryParams(['lokal' => '1'])->test(Login::class);
    }

    private function linkedUser(int $sdmUserId, string $role): User
    {
        $user = User::factory()->create(['sdm_user_id' => $sdmUserId, 'auth_provider' => 'sdm']);
        $user->syncRoles([$role]);

        return $user;
    }

    private function withState(string $state): self
    {
        return $this->withSession(['sdm.state' => $state]);
    }

    private function code(): string
    {
        return str_repeat('a', 64);
    }

    /** @param array<string, mixed> $profile */
    private function fakeExchange(array $profile): void
    {
        Http::fake([
            'sdm.test/api/v2/sso/exchange' => Http::response(['user' => $profile]),
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function profile(array $overrides = []): array
    {
        return array_merge([
            'id' => 123,
            'nip' => '22041530',
            'username' => 'budi',
            'name' => 'Budi Santoso',
            'email' => 'budi@example.com',
            'phone' => '08123456789',
            'is_active' => true,
            'job_title' => 'Staf Mutu',
            'hierarchy' => ['level' => 6, 'label' => 'Staff'],
            'unit' => ['id' => 'uuid-igd', 'name' => 'IGD', 'slug' => 'igd'],
        ], $overrides);
    }
}
