<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Enums\ExportStatus;
use App\Filament\Pages\Auth\Login;
use App\Jobs\RenderSignedPdfJob;
use App\Livewire\ExportPreview;
use App\Models\Export;
use App\Models\ExportSignature;
use App\Models\User;
use App\Services\SdmDirectory;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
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
        $response = $this->withSession(['sdm.login_hint' => 'budi', 'sdm.expected' => 123])->get(route('sdm.redirect'));

        // Browser diarahkan ke alamat publik SDM, bukan nama container yang
        // hanya bisa diresolusi antar container.
        $response->assertRedirectContains('http://sdm.public.test/sso/authorize');
        $response->assertRedirectContains('client=simutu');
        $response->assertRedirectContains(urlencode(route('sdm.callback')));

        $this->assertNotEmpty(session('sdm.state'));
        $this->assertSame(123, session('sdm.expected'));
    }

    public function test_redirect_without_the_username_step_goes_back_to_login(): void
    {
        // Tanpa hint, SDM menerbitkan code untuk pemilik sesi portal mana pun
        // di browser ini tanpa password. Bookmark lama atau halaman login versi
        // lama tidak boleh bisa memulai perjalanan itu.
        $this->get(route('sdm.redirect'))->assertRedirect('/login');
        $this->withSession(['sdm.login_hint' => 'budi'])->get(route('sdm.redirect'))->assertRedirect('/login');
        $this->withSession(['sdm.expected' => 5])->get(route('sdm.redirect'))->assertRedirect('/login');

        $this->assertNull(session('sdm.state'));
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

        $this->withState('abc123', 321)
            ->get(route('sdm.callback', ['code' => $this->code(), 'state' => 'abc123']))
            ->assertRedirect('/unit');

        $this->assertAuthenticatedAs($user);
        $this->assertNotNull($user->fresh()->last_login_at);
    }

    public function test_signature_reauthentication_returns_through_existing_sso_callback(): void
    {
        Queue::fake();
        $user = $this->linkedUser(321, 'pengisi_data_unit');
        $export = Export::factory()->create(['user_id' => $user->id, 'status' => ExportStatus::Ready]);
        $signature = ExportSignature::create([
            'export_id' => $export->id,
            'user_id' => $user->id,
            'slot' => 'verifikasi',
            'label_jabatan' => 'Ketua Komite Mutu',
        ]);
        $state = str_repeat('s', 40);
        $authTime = now()->timestamp;

        $reauthUrl = app(SdmDirectory::class)->reauthenticationUrl($state, 'budi');
        $this->assertStringContainsString(urlencode(route('sdm.callback')), $reauthUrl);
        $this->assertStringNotContainsString('/auth/sdm/signature/callback', $reauthUrl);

        Http::fake([
            'sdm.test/api/v2/sso/exchange' => Http::response([
                'user' => $this->profile(['id' => 321]),
                'auth_time' => $authTime,
            ]),
        ]);

        $this->actingAs($user)
            ->withSession([
                'sdm.signature.state' => $state,
                'sdm.signature.id' => $signature->id,
                'sdm.signature.actor' => $user->id,
                'sdm.signature.sdm_id' => 321,
                'sdm.signature.requested_at' => now()->subMinute()->timestamp,
            ])
            ->get(route('sdm.callback', ['code' => $this->code(), 'state' => $state]))
            ->assertRedirect(route('exports.view', ['export' => $export->id]));

        $this->assertNotNull($signature->fresh()->signed_at);
        Queue::assertPushed(RenderSignedPdfJob::class, 1);
    }

    public function test_confirm_in_sdm_button_sends_employee_to_the_registered_callback(): void
    {
        $user = $this->linkedUser(321, 'pengisi_data_unit');
        $export = Export::factory()->create(['user_id' => $user->id, 'status' => ExportStatus::Ready]);
        $signature = ExportSignature::create([
            'export_id' => $export->id,
            'user_id' => $user->id,
            'slot' => 'verifikasi',
            'label_jabatan' => 'Ketua Komite Mutu',
        ]);
        Http::fake(['sdm.test/api/v2/employees/321' => Http::response(['user' => $this->profile(['id' => 321])])]);

        $component = Livewire::actingAs($user)
            ->test(ExportPreview::class, ['export' => $export])
            ->call('openModal', $signature->id)
            ->call('beginSdmReauthentication');

        $component->assertHasNoErrors()->assertSet('errorMsg', '');
        $url = $component->effects['redirect'] ?? '';
        $this->assertStringStartsWith('http://sdm.public.test/sso/reauthenticate?', $url);
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        // Alamat ini dicocokkan persis oleh SDM; yang tidak terdaftar berakhir 400.
        $this->assertSame(route('sdm.callback'), $query['redirect_uri']);
        $this->assertSame('budi', $query['login_hint']);
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9_-]{20,100}$/', $query['state']);
    }

    public function test_preview_opened_while_pdf_renders_polls_until_the_signed_pdf_is_ready(): void
    {
        $user = $this->linkedUser(321, 'pengisi_data_unit');
        $rendering = Export::factory()->create(['user_id' => $user->id, 'status' => ExportStatus::Rendering]);
        $ready = Export::factory()->create(['user_id' => $user->id, 'status' => ExportStatus::Ready]);

        // Kembali dari konfirmasi SDM: halaman dibuka baru, PDF masih dirender.
        Livewire::actingAs($user)->test(ExportPreview::class, ['export' => $rendering])
            ->assertSet('waitingForRender', true)
            ->assertSeeHtml('wire:poll.1s="checkRenderStatus"')
            ->assertSee('Tanda tangan tersimpan');

        $rendering->update(['status' => ExportStatus::Signed]);

        Livewire::actingAs($user)->test(ExportPreview::class, ['export' => $rendering])
            ->assertSet('waitingForRender', false);

        Livewire::actingAs($user)->test(ExportPreview::class, ['export' => $ready])
            ->assertSet('waitingForRender', false);
    }

    public function test_admin_lands_on_admin_panel(): void
    {
        $this->linkedUser(322, 'admin');
        $this->fakeExchange($this->profile(['id' => 322]));

        $this->withState('s', 322)
            ->get(route('sdm.callback', ['code' => $this->code(), 'state' => 's']))
            ->assertRedirect('/admin');
    }

    public function test_employee_without_simutu_account_gets_explanation_page(): void
    {
        $this->fakeExchange($this->profile(['id' => 999, 'name' => 'Budi Santoso']));

        $this->withState('s', 999)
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

        $this->withState('s', 323)
            ->get(route('sdm.callback', ['code' => $this->code(), 'state' => 's']))
            ->assertRedirect('/login');

        $this->assertGuest();
    }

    public function test_hard_locked_account_is_refused(): void
    {
        $user = $this->linkedUser(324, 'pengisi_data_unit');
        $user->forceFill(['lock_type' => 'hard', 'locked_at' => now()])->save();

        $this->fakeExchange($this->profile(['id' => 324]));

        $this->withState('s', 324)
            ->get(route('sdm.callback', ['code' => $this->code(), 'state' => 's']))
            ->assertRedirect('/login');

        $this->assertGuest();
    }

    public function test_mismatched_state_is_rejected_before_calling_sdm(): void
    {
        Http::fake();

        $this->linkedUser(325, 'admin');

        $this->withState('yang-benar', 325)
            ->get(route('sdm.callback', ['code' => $this->code(), 'state' => 'punya-penyerang']))
            ->assertRedirect('/login');

        $this->assertGuest();
        Http::assertNothingSent();
    }

    public function test_state_is_single_use(): void
    {
        $this->linkedUser(326, 'admin');
        $this->fakeExchange($this->profile(['id' => 326]));

        $this->withState('sekali', 326);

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

        $this->withState('s', 327)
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

    public function test_login_page_starts_with_username_only_when_sso_is_on(): void
    {
        // Tidak ada pilihan "akun SDM / akun SIMUTU": pegawai tidak tahu
        // akunnya jenis yang mana, jadi SIMUTU yang memutuskan.
        $this->get('/login')
            ->assertOk()
            ->assertSee('Username atau NIP')
            ->assertSee('Lanjut')
            ->assertDontSee('Masuk dengan akun karyawan');

        $this->loginPage()->assertSet('step', 'identify');
    }

    public function test_login_form_still_shows_when_sso_is_off(): void
    {
        config(['services.sdm.client_key' => '']);

        $this->loginPage()->assertSet('step', 'password');
    }

    public function test_local_query_shows_username_and_password_at_once(): void
    {
        // Jalan keluar saat portal SDM mati. Tanpa ini tidak seorang pun bisa
        // masuk, termasuk admin yang harus memperbaikinya.
        $this->localLoginForm()
            ->assertSet('step', 'password')
            ->assertSet('localMode', true);
    }

    public function test_linked_account_is_sent_to_sdm_with_its_sdm_username(): void
    {
        $user = $this->linkedUser(340, 'pengisi_data_unit');
        $user->update(['username' => 'perawat01']);

        // Username SDM berbeda dari username SIMUTU: yang dikirim ke SDM
        // harus yang dikenal SDM.
        Http::fake([
            'sdm.test/api/v2/employees/340' => Http::response(['user' => $this->profile(['id' => 340, 'username' => 'budi.s'])]),
        ]);

        $this->loginPage()
            ->set('data.username', 'perawat01')
            ->call('submit')
            ->assertRedirect(route('sdm.redirect'));

        $this->assertSame('budi.s', session('sdm.login_hint'));
        $this->assertSame(340, session('sdm.expected'));
        $this->assertGuest();
    }

    public function test_linked_account_is_found_by_nip_too(): void
    {
        $user = $this->linkedUser(341, 'pengisi_data_unit');
        $user->update(['nip' => '19900101']);

        Http::fake([
            'sdm.test/api/v2/employees/341' => Http::response(['user' => $this->profile(['id' => 341, 'username' => 'siti'])]),
        ]);

        $this->loginPage()
            ->set('data.username', ' 19900101 ')
            ->call('submit')
            ->assertRedirect(route('sdm.redirect'));

        $this->assertSame('siti', session('sdm.login_hint'));
    }

    public function test_linked_account_is_not_sent_to_sdm_without_a_hint(): void
    {
        // Berangkat tanpa hint berarti SDM memakai sesi portal siapa pun yang
        // tertinggal di browser ini, dan pegawai bisa mendarat di akun orang
        // lain. Lebih baik berhenti dengan pesan yang jelas.
        $this->linkedUser(342, 'pengisi_data_unit')->update(['username' => 'perawat02']);

        Http::fake(fn () => throw new ConnectionException('SDM mati'));

        $this->loginPage()
            ->set('data.username', 'perawat02')
            ->call('submit')
            ->assertNoRedirect()
            ->assertHasErrors(['data.username']);

        $this->assertNull(session('sdm.login_hint'));
        $this->assertNull(session('sdm.expected'));
    }

    public function test_local_account_gets_password_field_on_the_same_page(): void
    {
        $user = User::factory()->create(['username' => 'admindarurat', 'password' => Hash::make('rahasia123')]);
        $user->syncRoles(['admin']);

        Http::fake();

        $this->loginPage()
            ->set('data.username', 'admindarurat')
            ->call('submit')
            ->assertNoRedirect()
            ->assertSet('step', 'password')
            ->assertDispatched('login-step-password')
            ->set('data.password', 'rahasia123')
            ->call('submit')
            ->assertHasNoErrors();

        // Akun SIMUTU dikenali tanpa bertanya ke SDM.
        Http::assertNothingSent();
        $this->assertAuthenticatedAs($user);
    }

    public function test_employee_known_only_to_sdm_is_sent_to_sdm(): void
    {
        // Pegawai sering mengetik NIK SDM-nya. Setelah login di SDM, yang belum
        // didaftarkan mendapat halaman "tanpa akses" yang menyebut namanya,
        // bukan pesan "password salah" di sini.
        Http::fake([
            'sdm.test/api/v2/employees*' => Http::response(['data' => [
                $this->profile(['id' => 343, 'username' => '3201010101', 'nip' => '777']),
            ]]),
        ]);

        $this->loginPage()
            ->set('data.username', '3201010101')
            ->call('submit')
            ->assertRedirect(route('sdm.redirect'));

        $this->assertSame('3201010101', session('sdm.login_hint'));
        $this->assertSame(343, session('sdm.expected'));
    }

    public function test_partial_sdm_match_is_not_treated_as_the_employee(): void
    {
        Http::fake([
            'sdm.test/api/v2/employees*' => Http::response(['data' => [
                $this->profile(['id' => 344, 'username' => 'budi.santoso', 'nip' => '888']),
            ]]),
        ]);

        $this->loginPage()
            ->set('data.username', 'budi')
            ->call('submit')
            ->assertNoRedirect()
            ->assertSet('step', 'password');
    }

    public function test_unknown_username_looks_exactly_like_a_local_account(): void
    {
        // Halaman login tidak boleh dipakai menebak username mana yang ada.
        Http::fake(['sdm.test/api/v2/employees*' => Http::response(['data' => []])]);

        $this->loginPage()
            ->set('data.username', 'tidakada')
            ->call('submit')
            ->assertNoRedirect()
            ->assertSet('step', 'password')
            ->set('data.password', 'apapun')
            ->call('submit')
            ->assertHasErrors(['auth']);

        $this->assertGuest();
    }

    public function test_empty_username_is_rejected_before_any_lookup(): void
    {
        Http::fake();

        $this->loginPage()
            ->set('data.username', '   ')
            ->call('submit')
            ->assertHasErrors(['data.username'])
            ->assertSet('step', 'identify');

        Http::assertNothingSent();
    }

    public function test_change_username_returns_to_the_first_step(): void
    {
        Http::fake(['sdm.test/api/v2/employees*' => Http::response(['data' => []])]);

        $this->loginPage()
            ->set('data.username', 'salahketik')
            ->call('submit')
            ->assertSet('step', 'password')
            ->set('data.password', 'x')
            ->call('changeUsername')
            ->assertSet('step', 'identify')
            ->assertSet('data.password', null);
    }

    public function test_redirect_forwards_the_login_hint_once(): void
    {
        $response = $this->withSession(['sdm.login_hint' => 'budi.s', 'sdm.expected' => 7])->get(route('sdm.redirect'));

        $response->assertRedirectContains('login_hint=budi.s');
        $this->assertNull(session('sdm.login_hint'));

        // Perjalanan berikutnya tidak membawa hint lama, jadi tidak berangkat.
        $this->get(route('sdm.redirect'))->assertRedirect('/login');
    }

    public function test_redirect_drops_a_hint_sdm_would_reject(): void
    {
        $this->withSession(['sdm.login_hint' => 'budi santoso<script>', 'sdm.expected' => 7])
            ->get(route('sdm.redirect'))
            ->assertRedirect('/login');
    }

    public function test_failed_sso_shows_its_message_instead_of_bouncing_back(): void
    {
        // Memantulkan ke SDM lagi hanya menghasilkan putaran redirect tanpa
        // ujung, dan pesan kegagalannya tidak pernah terbaca.
        $this->linkedUser(329, 'admin');

        Http::fake(fn () => throw new ConnectionException('SDM mati'));

        $this->withState('s', 329)
            ->get(route('sdm.callback', ['code' => $this->code(), 'state' => 's']))
            ->assertRedirect('/login');

        $this->followingRedirects()
            ->withState('s', 329)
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

    private function loginPage(): Testable
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        return Livewire::test(Login::class);
    }

    /**
     * ?lokal=1: form username + password sekaligus, jalur cadangan saat portal
     * SDM mati dan untuk akun tertaut yang masih punya password SIMUTU.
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

    /** Sesi seperti setelah langkah 1: state plus id pegawai yang diketik. */
    private function withState(string $state, int $expectedSdmUserId): self
    {
        return $this->withSession(['sdm.state' => $state, 'sdm.expected' => $expectedSdmUserId]);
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
