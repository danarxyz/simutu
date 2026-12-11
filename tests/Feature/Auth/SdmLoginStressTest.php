<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Filament\Pages\Auth\Login;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Testing\TestResponse;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Stress test untuk satu janji: yang masuk SIMUTU selalu orang yang diketik di
 * halaman login, tidak pernah akun lain.
 *
 * Laporan asalnya: pegawai mencoba masuk sebagai karyawan, malah mendarat di
 * akun administrator. Penyebabnya sesi portal SDM milik admin yang masih hidup
 * di browser yang sama. Tanpa login_hint, SDM menerbitkan code untuk pemilik
 * sesi itu tanpa meminta password, dan SIMUTU dulu menerima identitas apa pun
 * yang kembali dari SDM.
 *
 * Portal SDM di sini ditiru dengan sengaja "jahat": SDM versi lama yang
 * mengabaikan hint dan selalu mengembalikan pemilik sesi yang tertinggal.
 * SIMUTU harus tetap aman walau SDM tidak membantu.
 */
class SdmLoginStressTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    private const PASSWORD = 'samasemua123';

    /** @var array<int, array<string, mixed>> direktori SDM tiruan, per id */
    private array $sdm = [];

    /** Pemilik sesi portal SDM yang tertinggal di browser, atau null. */
    private ?int $portalSessionOwner = null;

    /** Kalau true, portal SDM menghormati login_hint seperti versi baru. */
    private bool $portalHonoursHint = false;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.sdm.url' => 'http://sdm.test',
            'services.sdm.public_url' => 'http://sdm.public.test',
            'services.sdm.client_key' => 'test-key',
            'services.sdm.client_name' => 'simutu',
        ]);

        Filament::setCurrentPanel(Filament::getPanel('admin'));

        // Rute SSO dibatasi 10/menit per IP; ratusan perjalanan di sini dari
        // satu IP akan terkena 429 dan tidak menguji apa-apa.
        $this->withoutMiddleware(ThrottleRequests::class);

        $this->buildPeople();
        $this->fakePortal();
    }

    public function test_reported_case_admin_portal_session_never_opens_the_admin_account(): void
    {
        // Admin tadi login di portal SDM lalu tidak logout. Pegawai lain di
        // browser yang sama mengetik username-nya sendiri.
        $this->portalSessionOwner = 1;
        $employee = User::where('sdm_user_id', 101)->firstOrFail();

        $callback = $this->journey($employee->username);

        $this->assertGuest();
        $callback->assertRedirectContains('http://sdm.public.test/sso/logout');
        $callback->assertSessionHasErrors('auth');
        $this->assertStringContainsString('Admin Utama', session('errors')->first('auth'));

        // Portal sudah dikeluarkan. Percobaan berikutnya meminta password di
        // portal dan mengembalikan orang yang benar.
        $this->portalSessionOwner = null;
        $this->resetBrowser();
        $this->journey($employee->username);

        $this->assertAuthenticatedAs($employee);
    }

    public function test_danar_local_admin_not_in_sdm_only_opens_with_its_own_password(): void
    {
        // Kasus produksi: `danar` adalah admin lokal yang tidak ada di SDM,
        // dengan NIP 99999999. Di SDM ada akun bersama "Diklat" yang username
        // dan NIP-nya juga 99999999, dan sesi portal admin masih hidup.
        $this->sdm[631] = ['id' => 631, 'username' => '99999999', 'nip' => '99999999', 'name' => 'Diklat'];
        $danar = $this->user('danar', '99999999', null);
        $danar->syncRoles(['admin']);
        $this->portalSessionOwner = 1;

        foreach (['danar', '99999999', ' danar '] as $typed) {
            $this->resetBrowser();
            Http::fake($this->portalStub());

            $page = $this->stepOne($typed)
                ->assertNoRedirect()
                ->assertSet('step', 'password');

            // Akun SIMUTU menang atas direktori SDM: tidak bertanya ke SDM,
            // tidak berangkat ke portal yang masih login sebagai admin.
            $this->assertNull(session('sdm.expected'), "'{$typed}' berangkat ke SDM");
            Http::assertNothingSent();

            $page->set('data.password', 'salah')->call('submit');
            $this->assertFalse(Auth::check(), "'{$typed}' masuk dengan password salah");

            $page->set('data.password', self::PASSWORD)->call('submit');
            $this->assertSame($danar->id, Auth::id(), "'{$typed}' membuka akun lain");
        }
    }

    public function test_randomised_journeys_never_land_in_someone_elses_account(): void
    {
        mt_srand(20261211);

        $people = array_keys($this->sdm);
        $identifiers = $this->identifierPool();
        $logins = 0;
        $refusals = 0;

        for ($i = 0; $i < 400; $i++) {
            $this->resetBrowser();

            $typed = $identifiers[mt_rand(0, count($identifiers) - 1)];
            $this->portalHonoursHint = mt_rand(0, 1) === 1;
            $this->portalSessionOwner = mt_rand(0, 2) === 0 ? null : $people[mt_rand(0, count($people) - 1)];

            $component = $this->stepOne($typed);
            $expected = session('sdm.expected');

            if ($expected === null) {
                // Tidak berangkat ke SDM: kolom password lokal atau pesan
                // galat. Tidak boleh ada sesi.
                $this->assertFalse(Auth::check(), "#{$i} '{$typed}' masuk tanpa SDM dan tanpa password");
                $component->assertNoRedirect();

                continue;
            }

            $this->assertSame($this->intendedSdmId($typed), $expected, "#{$i} '{$typed}' menunjuk pegawai SDM yang salah");

            $this->completeAtSdm();

            if (! Auth::check()) {
                $refusals++;

                continue;
            }

            $logins++;
            $user = Auth::user();
            $this->assertSame($expected, (int) $user->sdm_user_id, "#{$i} '{$typed}' mendarat di akun {$user->username}");
            $this->assertSame($this->intendedSimutuUserId($typed), $user->id, "#{$i} '{$typed}' mendarat di akun {$user->username}");
        }

        // Pastikan dua cabang benar-benar terlatih, bukan lulus karena kosong.
        $this->assertGreaterThan(30, $logins);
        $this->assertGreaterThan(30, $refusals);
    }

    public function test_password_path_resolves_username_before_nip(): void
    {
        // Semua akun di sini berbagi password yang sama, seperti password awal
        // yang dibagikan admin. Jadi satu-satunya yang menentukan akun mana
        // yang terbuka adalah resolusi username/NIP.

        foreach ($this->identifierPool() as $typed) {
            $this->resetBrowser();

            Livewire::withQueryParams(['lokal' => '1'])
                ->test(Login::class)
                ->set('data.username', $typed)
                ->set('data.password', self::PASSWORD)
                ->call('authenticate');

            $expected = $this->expectedPasswordAccount($typed);

            if ($expected === null) {
                $this->assertFalse(Auth::check(), "'{$typed}' membuka akun padahal tidak menunjuk tepat satu akun");
            } else {
                $this->assertSame($expected->id, Auth::id(), "'{$typed}' membuka akun yang salah");
            }
        }
    }

    public function test_two_tabs_cannot_swap_identities(): void
    {
        $budi = User::where('sdm_user_id', 101)->firstOrFail();
        $siti = User::where('sdm_user_id', 102)->firstOrFail();

        // Tab 1 mengetik Budi dan berangkat ke SDM.
        $this->stepOne($budi->username);
        $tab1 = $this->get(route('sdm.redirect'));
        $state1 = $this->stateFrom($tab1->headers->get('Location'));

        // Tab 2 mengetik Siti dan berangkat juga, menimpa perjalanan tab 1.
        $this->stepOne($siti->username);
        $tab2 = $this->get(route('sdm.redirect'));
        $state2 = $this->stateFrom($tab2->headers->get('Location'));

        // Portal di tab 2 ternyata masih sesi Budi dari tab 1.
        $this->portalSessionOwner = 101;
        $this->get(route('sdm.callback', ['code' => $this->code(), 'state' => $state2]));
        $this->assertGuest();

        // Tab 1 yang menyusul memakai state yang sudah tidak berlaku.
        $this->get(route('sdm.callback', ['code' => $this->code(), 'state' => $state1]))->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_callback_replay_after_success_is_refused(): void
    {
        $budi = User::where('sdm_user_id', 101)->firstOrFail();

        $this->stepOne($budi->username);
        $state = $this->stateFrom($this->get(route('sdm.redirect'))->headers->get('Location'));
        $this->portalSessionOwner = 101;
        $this->get(route('sdm.callback', ['code' => $this->code(), 'state' => $state]));
        $this->assertAuthenticatedAs($budi);

        Auth::logout();

        // Code dan state yang sama dipakai lagi (riwayat browser, tombol back).
        $this->get(route('sdm.callback', ['code' => $this->code(), 'state' => $state]))->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_session_from_before_this_change_cannot_finish_a_login(): void
    {
        // Perjalanan yang dimulai versi lama (state tanpa id yang diharapkan)
        // saat deploy berlangsung: ditolak, bukan diterima tanpa pemeriksaan.
        $this->portalSessionOwner = 1;

        $this->withSession(['sdm.state' => 'lama'])
            ->get(route('sdm.callback', ['code' => $this->code(), 'state' => 'lama']))
            ->assertRedirect('/login');

        $this->assertGuest();
    }

    public function test_forged_expected_id_types_are_refused(): void
    {
        $this->portalSessionOwner = 1;

        foreach (['1', 1.0, true, [1], null, 0, -1] as $forged) {
            $this->resetBrowser();

            $this->withSession(['sdm.state' => 's', 'sdm.expected' => $forged])
                ->get(route('sdm.callback', ['code' => $this->code(), 'state' => 's']));

            $this->assertFalse(Auth::check(), 'expected = '.var_export($forged, true));
        }
    }

    public function test_callback_while_someone_is_signed_in_changes_nothing(): void
    {
        // Rute SSO memakai middleware guest: selama sesi SIMUTU admin masih
        // hidup, callback tidak menukar code dan tidak mengganti siapa pun.
        // Ini juga berarti sesi SIMUTU yang tidak di-logout (14 hari) tetap
        // milik orang terakhir di browser itu: logout adalah satu-satunya
        // pemutusnya.
        $admin = User::where('sdm_user_id', 1)->firstOrFail();
        $this->portalSessionOwner = 101;

        $this->actingAs($admin)
            ->withSession(['sdm.state' => 's', 'sdm.expected' => 101])
            ->get(route('sdm.callback', ['code' => $this->code(), 'state' => 's']))
            ->assertRedirect();

        $this->assertAuthenticatedAs($admin);
        Http::assertNotSent(fn (HttpRequest $r): bool => str_contains($r->url(), '/sso/exchange'));
    }

    // ------------------------------------------------------------------
    // Perjalanan
    // ------------------------------------------------------------------

    /** Langkah 1 di halaman login SIMUTU. */
    private function stepOne(string $typed): Testable
    {
        RateLimiter::clear('login-sdm-lookup:127.0.0.1');

        return Livewire::test(Login::class)
            ->set('data.username', $typed)
            ->call('submit');
    }

    /** Berangkat ke SDM lalu kembali ke callback, seperti browser. */
    private function completeAtSdm(): TestResponse
    {
        $redirect = $this->get(route('sdm.redirect'));
        $location = (string) $redirect->headers->get('Location');

        $this->assertStringStartsWith('http://sdm.public.test/sso/authorize', $location);
        $this->assertStringContainsString('login_hint=', $location);

        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);
        $this->lastHint = (string) $query['login_hint'];

        return $this->get(route('sdm.callback', ['code' => $this->code(), 'state' => $query['state']]));
    }

    private string $lastHint = '';

    private function journey(string $typed): TestResponse
    {
        $this->stepOne($typed);

        return $this->completeAtSdm();
    }

    private function resetBrowser(): void
    {
        if (Auth::check()) {
            Auth::logout();
        }

        $this->flushSession();
        session()->flush();
    }

    private function stateFrom(?string $location): string
    {
        parse_str((string) parse_url((string) $location, PHP_URL_QUERY), $query);

        return (string) $query['state'];
    }

    private function code(): string
    {
        return str_repeat('c', 64);
    }

    // ------------------------------------------------------------------
    // Orang-orang dan portal SDM tiruan
    // ------------------------------------------------------------------

    private function buildPeople(): void
    {
        // SDM: username = NIK, nip terpisah. Sengaja dibuat mirip satu sama
        // lain supaya pencarian sebagian ikut teruji.
        $this->sdm[1] = ['id' => 1, 'username' => '3201000001', 'nip' => '22041526', 'name' => 'Admin Utama'];

        for ($n = 101; $n <= 112; $n++) {
            $this->sdm[$n] = ['id' => $n, 'username' => '32010001'.$n, 'nip' => '1700'.$n, 'name' => 'Pegawai '.$n];
        }

        // Pegawai SDM yang belum punya akun SIMUTU.
        $this->sdm[200] = ['id' => 200, 'username' => '3201000200', 'nip' => '1900200', 'name' => 'Belum Terdaftar'];

        $admin = $this->user('ptsuad', '22041526', 1);
        $admin->syncRoles(['admin']);
        $admin->forceFill(['is_superadmin' => true])->save();

        foreach (range(101, 112) as $n) {
            $role = $n % 3 === 0 ? 'penanggungjawab_unit' : 'admin';
            $this->user('EMP_'.$n, '1700'.$n, $n)->syncRoles([$role]);
        }

        // Akun lokal tanpa SDM.
        $this->user('admindarurat', 'L000000001', null)->syncRoles(['admin']);

        // Tabrakan: username akun lokal sama dengan NIP pegawai 105. Username
        // persis harus menang di kedua langkah.
        $this->user('1700105', 'L000000002', null)->syncRoles(['admin']);

        // Akun lokal yang masuk lewat NIP-nya. (NIP unik di database, jadi NIP
        // ganda tidak bisa dibuat di sini; kodenya tetap menolak kalau ada.)
        $this->user('lokal_nip', '888888', null)->syncRoles(['admin']);
    }

    private function user(string $username, string $nip, ?int $sdmId): User
    {
        return User::factory()->create([
            'username' => $username,
            'nip' => $nip,
            'sdm_user_id' => $sdmId,
            'auth_provider' => $sdmId ? 'sdm' : 'local',
            'password' => Hash::make(self::PASSWORD),
            'is_active' => true,
        ]);
    }

    private function fakePortal(): void
    {
        Http::fake($this->portalStub());
    }

    private function portalStub(): \Closure
    {
        return function (HttpRequest $request) {
            $path = (string) parse_url($request->url(), PHP_URL_PATH);

            if ($path === '/api/v2/sso/exchange') {
                // Sesi portal yang tertinggal menang, kecuali portal versi baru
                // yang menghormati hint (sesi orang lain dikeluarkan dan
                // pegawai memasukkan password sendiri).
                $owner = $this->portalSessionOwner;

                if ($owner === null || ($this->portalHonoursHint && $this->sdm[$owner]['username'] !== $this->lastHint)) {
                    $owner = $this->idForSdmUsername($this->lastHint);
                }

                return Http::response(['user' => $this->profile($owner)]);
            }

            if (preg_match('#^/api/v2/employees/(\d+)$#', $path, $m)) {
                $id = (int) $m[1];

                return isset($this->sdm[$id])
                    ? Http::response(['user' => $this->profile($id)])
                    : Http::response(['error_code' => 'NOT_FOUND'], 404);
            }

            if ($path === '/api/v2/employees') {
                parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);
                $q = mb_strtolower((string) ($query['q'] ?? ''));

                $hits = array_values(array_filter($this->sdm, fn (array $e): bool => $q !== '' && (
                    str_contains(mb_strtolower($e['username']), $q) || str_contains(mb_strtolower($e['nip']), $q)
                    || str_contains(mb_strtolower($e['name']), $q)
                )));

                return Http::response(['data' => array_map(fn (array $e): array => $this->profile($e['id']), $hits)]);
            }

            return Http::response([], 404);
        };
    }

    /** @return array<string, mixed> */
    private function profile(int $id): array
    {
        return $this->sdm[$id] + ['is_active' => true, 'unit' => ['name' => 'IGD']];
    }

    private function idForSdmUsername(string $username): int
    {
        foreach ($this->sdm as $id => $e) {
            if ($e['username'] === $username) {
                return $id;
            }
        }

        $this->fail("Hint '{$username}' tidak dikenal portal tiruan");
    }

    // ------------------------------------------------------------------
    // Jawaban yang benar, dihitung terpisah dari kode yang diuji
    // ------------------------------------------------------------------

    /** @return list<string> */
    private function identifierPool(): array
    {
        $pool = ['admindarurat', 'ptsuad', '22041526', '1700105', '888888', 'lokal_nip', 'L000000002', 'tidakada', 'EMP_1', '1700', 'pegawai',
            '3201000200', '1900200', '3201000001', 'PTSUAD', ' ptsuad ', 'emp_101', ''];

        foreach (range(101, 112) as $n) {
            $pool[] = 'EMP_'.$n;
            $pool[] = '1700'.$n;
            $pool[] = '32010001'.$n;
        }

        return $pool;
    }

    /** Pegawai SDM yang dimaksud ketikan ini, menurut aturan langkah 1. */
    private function intendedSdmId(string $typed): ?int
    {
        $user = $this->expectedPasswordAccount($typed);

        if ($user !== null) {
            return $user->sdm_user_id === null ? null : (int) $user->sdm_user_id;
        }

        $t = mb_strtolower(trim($typed));

        foreach ($this->sdm as $id => $e) {
            if ($t !== '' && ($t === mb_strtolower($e['username']) || $t === mb_strtolower($e['nip']))) {
                return $id;
            }
        }

        return null;
    }

    private function intendedSimutuUserId(string $typed): ?int
    {
        $sdmId = $this->intendedSdmId($typed);

        return $sdmId === null ? null : User::where('sdm_user_id', $sdmId)->value('id');
    }

    /** Akun yang boleh terbuka dengan password: username persis, atau NIP milik tepat satu akun. */
    private function expectedPasswordAccount(string $typed): ?User
    {
        $t = trim($typed);

        if ($t === '') {
            return null;
        }

        $byUsername = User::all()->first(fn (User $u): bool => $u->username === $t);

        if ($byUsername !== null) {
            return $byUsername;
        }

        $byNip = User::all()->filter(fn (User $u): bool => $u->nip === $t);

        return $byNip->count() === 1 ? $byNip->first() : null;
    }
}
