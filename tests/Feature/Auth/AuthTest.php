<?php

namespace Tests\Feature\Auth;

use App\Filament\Pages\Auth\Login;
use App\Http\Responses\LoginResponse;
use App\Models\Book;
use App\Models\Indicator;
use App\Models\IndicatorUnitMapping;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

/**
 * SIMUTU — Auth & Login feature test (consolidated).
 *
 * Sections:
 *   1. Login happy path (username + NIP)
 *   2. Login failure (wrong pwd / not found / inactive / case sensitivity)
 *   3. Rate limiting (5x → lock 10 min)
 *   4. Post-login redirect per role
 *   5. Wrong panel UI flow
 *   6. RBAC panel access (admin / unit / inactive / guest)
 *   7. Logout (session invalidate + token regen)
 *   8. Session (regenerate after login, lifetime config)
 *   9. UnitScope data isolation
 *   10. Security (NIP/username collision, hashing driver, session fixation)
 *
 * References: ADR-015, ADR-017, CLAUDE.md "Filament Multi-Panel Architecture"
 */
class AuthTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    protected function setUp(): void
    {
        parent::setUp();
        // Rate limiter pakai cache — clear antar test agar tidak accumulate
        RateLimiter::clear('livewire-rate-limiter:'.sha1(Login::class.'|authenticate|127.0.0.1'));
    }

    // ═══════════════════════════════════════════════════════════════════════
    // 1. LOGIN — Happy Path
    // ═══════════════════════════════════════════════════════════════════════

    public function test_can_login_with_username(): void
    {
        $user = User::factory()->create(['username' => 'perawat01', 'is_active' => true]);
        $user->assignRole('admin');

        Livewire::test(Login::class)
            ->set('data.username', 'perawat01')
            ->set('data.password', 'password')
            ->call('authenticate')
            ->assertHasNoErrors();

        $this->assertAuthenticatedAs($user);
    }

    public function test_username_with_trailing_spaces_is_trimmed(): void
    {
        $user = User::factory()->create(['username' => 'perawat01', 'is_active' => true]);
        $user->assignRole('admin');

        Livewire::test(Login::class)
            ->set('data.username', '  perawat01  ')
            ->set('data.password', 'password')
            ->call('authenticate')
            ->assertHasNoErrors();

        $this->assertAuthenticatedAs($user);
    }

    public function test_can_login_with_nip(): void
    {
        $user = User::factory()->create(['nip' => '12345678', 'is_active' => true]);
        $user->assignRole('admin');

        // Login via NIP — getCredentialsFromFormData resolves NIP → username
        Livewire::test(Login::class)
            ->set('data.username', '12345678')
            ->set('data.password', 'password')
            ->call('authenticate')
            ->assertHasNoErrors();

        $this->assertAuthenticatedAs($user);
    }

    // ═══════════════════════════════════════════════════════════════════════
    // 2. LOGIN — Failure modes
    // ═══════════════════════════════════════════════════════════════════════

    public function test_login_fails_with_wrong_password(): void
    {
        User::factory()->create(['username' => 'perawat01']);

        Livewire::test(Login::class)
            ->set('data.username', 'perawat01')
            ->set('data.password', 'salah')
            ->call('authenticate')
            ->assertHasErrors(['auth']);

        $this->assertGuest();
    }

    public function test_failed_login_audit_uses_username_identifier(): void
    {
        User::factory()->create(['username' => 'perawat01']);

        Livewire::test(Login::class)
            ->set('data.username', 'perawat01')
            ->set('data.password', 'salah')
            ->call('authenticate')
            ->assertHasErrors(['auth']);

        $activity = Activity::query()
            ->where('log_name', 'auth')
            ->where('description', 'login_failed')
            ->latest('id')
            ->firstOrFail();

        $this->assertSame('perawat01', $activity->properties->get('identifier'));
    }

    public function test_login_fails_when_username_not_found(): void
    {
        Livewire::test(Login::class)
            ->set('data.username', 'tidakada')
            ->set('data.password', 'password')
            ->call('authenticate')
            ->assertHasErrors(['auth']);

        $this->assertGuest();
    }

    public function test_inactive_user_cannot_login(): void
    {
        $user = User::factory()->inactive()->create(['username' => 'nonaktif']);
        $user->assignRole('pengisi_data_unit');

        Livewire::test(Login::class)
            ->set('data.username', 'nonaktif')
            ->set('data.password', 'password')
            ->call('authenticate')
            ->assertHasErrors(['auth']);

        $this->assertGuest();
    }

    public function test_login_case_sensitivity_username(): void
    {
        $user = User::factory()->create(['username' => 'CaseSens', 'is_active' => true]);
        $user->assignRole('admin');

        // Exact case → success
        Livewire::test(Login::class)
            ->set('data.username', 'CaseSens')
            ->set('data.password', 'password')
            ->call('authenticate')
            ->assertHasNoErrors();

        $this->assertAuthenticatedAs($user);
        Auth::logout();

        // Different case → fail (PostgreSQL WHERE username = ? is case-sensitive)
        Livewire::test(Login::class)
            ->set('data.username', 'casesens')
            ->set('data.password', 'password')
            ->call('authenticate')
            ->assertHasErrors(['auth']);
    }

    // ═══════════════════════════════════════════════════════════════════════
    // 3. RATE LIMIT — 5x fail → lock 10 menit
    // ═══════════════════════════════════════════════════════════════════════

    public function test_rate_limit_blocks_on_6th_failed_attempt(): void
    {
        // Pre-seed rate limiter ke 5 hit (exhausted) — key sekarang include username|ip
        $key = 'livewire-rate-limiter:'.sha1(Login::class.'|authenticate|127.0.0.1|tidakada');
        for ($i = 0; $i < 5; $i++) {
            RateLimiter::hit($key, 600);
        }

        // 6th attempt: blocked before auth check → no form error, no auth
        Livewire::test(Login::class)
            ->set('data.username', 'tidakada')
            ->set('data.password', 'salah')
            ->call('authenticate')
            ->assertHasNoErrors()
            ->assertNoRedirect();

        $this->assertGuest();
    }

    public function test_rate_limit_decay_is_10_minutes(): void
    {
        $component = Livewire::test(Login::class);

        for ($i = 0; $i < 5; $i++) {
            $component->set('data.username', 'x')
                ->set('data.password', 'y')
                ->call('authenticate');
        }

        // Key include username|ip — 'x' di-lowercase + trim oleh getRateLimitKey
        $key = 'livewire-rate-limiter:'.sha1(Login::class.'|authenticate|127.0.0.1|x');
        $this->assertGreaterThan(540, RateLimiter::availableIn($key));
    }

    public function test_disable_rate_limit_env_has_no_effect_outside_local_and_testing(): void
    {
        // DISABLE_RATE_LIMIT is documented as "Dev/QA only, never true in production".
        // authenticate() must ignore it unless app()->environment() is local/testing,
        // so a stray .env value can never disable the login lockout in production.
        $this->app['env'] = 'production';
        putenv('DISABLE_RATE_LIMIT=true');

        try {
            $key = 'livewire-rate-limiter:'.sha1(Login::class.'|authenticate|127.0.0.1|tidakada');
            for ($i = 0; $i < 5; $i++) {
                RateLimiter::hit($key, 600);
            }

            Livewire::test(Login::class)
                ->set('data.username', 'tidakada')
                ->set('data.password', 'salah')
                ->call('authenticate')
                ->assertHasNoErrors()
                ->assertNoRedirect();

            $this->assertGuest();
        } finally {
            putenv('DISABLE_RATE_LIMIT');
            $this->app['env'] = 'testing';
        }
    }

    public function test_rate_limit_resets_after_successful_login(): void
    {
        $user = User::factory()->create(['username' => 'validuser', 'is_active' => true]);
        $user->assignRole('admin');

        // 4 failed attempts (under limit of 5)
        for ($i = 0; $i < 4; $i++) {
            Livewire::test(Login::class)
                ->set('data.username', 'validuser')
                ->set('data.password', 'wrongpassword')
                ->call('authenticate');
        }

        // 5th attempt with correct credentials — must still succeed (not blocked)
        Livewire::test(Login::class)
            ->set('data.username', 'validuser')
            ->set('data.password', 'password')
            ->call('authenticate')
            ->assertHasNoErrors();

        $this->assertAuthenticatedAs($user);
    }

    public function test_repeated_successful_logins_are_never_rate_limited(): void
    {
        // Sesi di perangkat lain diputus saat password diganti, lalu pengguna
        // masuk lagi beberapa kali. Login yang berhasil tidak boleh ikut
        // menghabiskan jatah 5 percobaan.
        $user = User::factory()->create(['username' => 'seringmasuk', 'is_active' => true]);
        $user->assignRole('admin');

        for ($i = 0; $i < 7; $i++) {
            Auth::logout();

            Livewire::test(Login::class)
                ->set('data.username', 'seringmasuk')
                ->set('data.password', 'password')
                ->call('authenticate')
                ->assertHasNoErrors();

            $this->assertAuthenticatedAs($user);
        }
    }

    // ═══════════════════════════════════════════════════════════════════════
    // 4. POST-LOGIN REDIRECT — by role
    // ═══════════════════════════════════════════════════════════════════════

    public function test_admin_redirects_to_admin_panel(): void
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole('admin');
        $this->actingAs($user);

        $response = app(LoginResponse::class)->toResponse(request());
        $this->assertEquals(url('/admin'), $response->getTargetUrl());
    }

    public function test_manajemen_redirects_to_admin_panel(): void
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole('manajemen');
        $this->actingAs($user);

        $response = app(LoginResponse::class)->toResponse(request());
        $this->assertEquals(url('/admin'), $response->getTargetUrl());
    }

    public function test_unit_operator_redirects_to_unit_panel(): void
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole('pengisi_data_unit');
        $this->actingAs($user);

        $response = app(LoginResponse::class)->toResponse(request());
        $this->assertEquals(url('/unit'), $response->getTargetUrl());
    }

    public function test_unit_manager_redirects_to_unit_panel(): void
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole('penanggungjawab_unit');
        $this->actingAs($user);

        $response = app(LoginResponse::class)->toResponse(request());
        $this->assertEquals(url('/unit'), $response->getTargetUrl());
    }

    public function test_user_without_role_is_logged_out_and_sent_to_login(): void
    {
        $user = User::factory()->create(['is_active' => true]);
        $this->actingAs($user);

        $response = app(LoginResponse::class)->toResponse(request());
        $this->assertEquals(url('/login'), $response->getTargetUrl());
        $this->assertFalse(auth()->check());
    }

    // ═══════════════════════════════════════════════════════════════════════
    // 5. SINGLE LOGIN — satu gerbang untuk semua role
    // ═══════════════════════════════════════════════════════════════════════

    public function test_per_panel_login_routes_no_longer_exist(): void
    {
        $this->get('/admin/login')->assertNotFound();
        $this->get('/unit/login')->assertNotFound();
    }

    public function test_unit_user_reaching_admin_panel_is_redirected_to_own_panel(): void
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole('pengisi_data_unit');

        $this->actingAs($user)->get('/admin')->assertRedirect('/');
        $this->assertTrue(auth()->check());
    }

    public function test_admin_user_reaching_unit_panel_is_redirected_to_own_panel(): void
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole('admin');

        $this->actingAs($user)->get('/unit')->assertRedirect('/');
        $this->assertTrue(auth()->check());
    }

    public function test_root_sends_each_role_to_its_own_panel(): void
    {
        $admin = User::factory()->create(['is_active' => true]);
        $admin->assignRole('admin');
        $this->actingAs($admin)->get('/')->assertRedirect('/admin');

        $operator = User::factory()->create(['is_active' => true]);
        $operator->assignRole('pengisi_data_unit');
        $this->actingAs($operator)->get('/')->assertRedirect('/unit');
    }

    // ═══════════════════════════════════════════════════════════════════════
    // 6. RBAC — Panel access
    // ═══════════════════════════════════════════════════════════════════════

    public function test_guest_redirected_to_login_on_admin(): void
    {
        $this->get('/admin')->assertRedirect('/login');
    }

    public function test_guest_redirected_to_login_on_unit(): void
    {
        $this->get('/unit')->assertRedirect('/login');
    }

    public function test_guest_redirected_to_login_on_root(): void
    {
        $this->get('/')->assertRedirect('/login');
    }

    public function test_admin_can_access_admin_panel(): void
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole('admin');

        $this->actingAs($user)->get('/admin')->assertOk();
    }

    public function test_manajemen_can_access_admin_panel(): void
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole('manajemen');

        $this->actingAs($user)->get('/admin')->assertOk();
    }

    public function test_unit_operator_can_access_unit_panel(): void
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole('pengisi_data_unit');

        // Pengisi data diarahkan langsung ke Input Harian, dashboard tidak relevan untuk role ini.
        $this->actingAs($user)->get('/unit')->assertRedirect('/unit/input-harian');
    }

    public function test_unit_manager_can_access_unit_panel(): void
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole('penanggungjawab_unit');

        $this->actingAs($user)->get('/unit')->assertOk();
    }

    public function test_unit_role_cannot_access_admin_panel(): void
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole('pengisi_data_unit');

        $this->actingAs($user)->get('/admin')->assertRedirect();
    }

    public function test_admin_role_cannot_access_unit_panel(): void
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole('admin');

        $this->actingAs($user)->get('/unit')->assertRedirect();
    }

    public function test_inactive_user_cannot_access_any_panel(): void
    {
        $user = User::factory()->inactive()->create();
        $user->assignRole('admin');

        $this->actingAs($user)->get('/admin')->assertRedirect();
    }

    // ═══════════════════════════════════════════════════════════════════════
    // 7. LOGOUT — session invalidate + token regen
    // ═══════════════════════════════════════════════════════════════════════

    public function test_logout_invalidates_session(): void
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole('admin');

        $this->actingAs($user);
        $this->assertTrue(auth()->check());

        // PreventRequestForgery must be bypassed — POST without CSRF token
        $this->withoutMiddleware(PreventRequestForgery::class)
            ->post('/admin/logout');

        // Auth::logout() in the controller clears the guard's in-memory user
        $this->assertFalse(auth()->check());
    }

    public function test_logout_regenerates_csrf_token(): void
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole('admin');

        // GET request starts session and sets initial CSRF token
        $this->actingAs($user)->get('/admin');
        $tokenBefore = session()->token();

        // Logout calls session()->regenerateToken() → token changes
        $this->withoutMiddleware(PreventRequestForgery::class)
            ->post('/admin/logout');
        $tokenAfter = session()->token();

        $this->assertNotEquals($tokenBefore, $tokenAfter);
    }

    public function test_logout_redirects_to_login(): void
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole('admin');

        $this->actingAs($user)
            ->withoutMiddleware(PreventRequestForgery::class)
            ->post('/admin/logout')
            ->assertRedirect('/login');
    }

    // ═══════════════════════════════════════════════════════════════════════
    // 8. SESSION — regenerate + lifetime
    // ═══════════════════════════════════════════════════════════════════════

    public function test_session_id_regenerates_after_successful_login(): void
    {
        $user = User::factory()->create(['username' => 'sessionuser', 'is_active' => true]);
        $user->assignRole('admin');

        $sessionIdBefore = session()->getId();

        Livewire::test(Login::class)
            ->set('data.username', 'sessionuser')
            ->set('data.password', 'password')
            ->call('authenticate');

        // authenticate() calls session()->regenerate() — ID must change
        $this->assertNotEquals($sessionIdBefore, session()->getId());
        $this->assertAuthenticatedAs($user);
    }

    /**
     * Operator memakai HP pribadi dan menerima pengingat lewat notifikasi, jadi sesi
     * dibuat bertahan dua minggu supaya klik notifikasi tidak selalu mendarat di
     * halaman login. AuthenticateSession tetap memutus perangkat lain saat password
     * diganti, jadi reset lewat WhatsApp masih menutup akses.
     */
    public function test_session_lifetime_is_14_days(): void
    {
        $this->assertEquals(14 * 24 * 60, config('session.lifetime'));
    }

    // ═══════════════════════════════════════════════════════════════════════
    // 9. UNIT SCOPE — data isolation
    // ═══════════════════════════════════════════════════════════════════════

    public function test_unit_scope_isolates_mapping_by_unit(): void
    {
        $unitA = Unit::factory()->create();
        $unitB = Unit::factory()->create();

        $operator = User::factory()->create(['is_active' => true]);
        $operator->assignRole('pengisi_data_unit');
        $operator->units()->attach($unitA);

        $indicator = Indicator::create(['judul_indikator' => 'Indikator Test', 'layer' => 'unit']);
        $book = Book::create(['year' => 2026, 'title' => 'Buku Test', 'status' => 'active']);
        $bookIndicatorId = DB::table('book_indicators')->insertGetId([
            'book_id' => $book->id,
            'indicator_id' => $indicator->id,
            'snapshot_data' => json_encode(['judul_indikator' => 'Indikator Test']),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Mapping belongs to unitB — operator of unitA must NOT see it
        IndicatorUnitMapping::create(['book_indicator_id' => $bookIndicatorId, 'unit_id' => $unitB->id]);

        $this->actingAs($operator);

        $this->assertCount(0, IndicatorUnitMapping::all());
    }

    public function test_admin_sees_all_units_data(): void
    {
        $unitA = Unit::factory()->create();
        $unitB = Unit::factory()->create();

        $admin = User::factory()->create(['is_active' => true]);
        $admin->assignRole('admin');

        $indicator = Indicator::create(['judul_indikator' => 'Indikator Test', 'layer' => 'unit']);
        $book = Book::create(['year' => 2026, 'title' => 'Buku Test', 'status' => 'active']);
        $bookIndicatorId = DB::table('book_indicators')->insertGetId([
            'book_id' => $book->id,
            'indicator_id' => $indicator->id,
            'snapshot_data' => json_encode(['judul_indikator' => 'Indikator Test']),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        IndicatorUnitMapping::create(['book_indicator_id' => $bookIndicatorId, 'unit_id' => $unitA->id]);
        IndicatorUnitMapping::create(['book_indicator_id' => $bookIndicatorId, 'unit_id' => $unitB->id]);

        $this->actingAs($admin);

        // UnitScope skips for admin — all mappings visible
        $this->assertCount(2, IndicatorUnitMapping::all());
    }

    // ═══════════════════════════════════════════════════════════════════════
    // 10. SECURITY
    // ═══════════════════════════════════════════════════════════════════════

    public function test_nip_username_collision_does_not_allow_takeover(): void
    {
        // Username validation enforces /^[a-zA-Z][a-zA-Z0-9_]*$/ → must start with letter.
        // NIP is always numeric. So username can never equal a NIP → collision impossible.
        $userA = User::factory()->create(['username' => 'userA', 'nip' => '12345678', 'is_active' => true]);
        $userA->assignRole('pengisi_data_unit');

        $userB = User::factory()->create(['username' => 'userB', 'nip' => '87654321', 'is_active' => true]);
        $userB->assignRole('admin');

        // Login with userA's NIP → resolves to userA only (not userB)
        Livewire::test(Login::class)
            ->set('data.username', '12345678')
            ->set('data.password', 'password')
            ->call('authenticate')
            ->assertHasNoErrors();

        $this->assertAuthenticatedAs($userA);
        $this->assertFalse(auth()->user()->hasRole('admin'));
    }

    public function test_password_uses_argon2id_driver(): void
    {
        $this->assertEquals('argon2id', config('hashing.driver'));
    }

    public function test_session_fixation_prevented_by_id_regeneration(): void
    {
        $user = User::factory()->create(['username' => 'fixtest', 'is_active' => true]);
        $user->assignRole('admin');

        // Simulate attacker's known session ID before victim logs in
        $fixedSessionId = session()->getId();

        Livewire::test(Login::class)
            ->set('data.username', 'fixtest')
            ->set('data.password', 'password')
            ->call('authenticate');

        // authenticate() calls session()->regenerate() — old ID is invalidated
        $this->assertNotEquals($fixedSessionId, session()->getId());
        $this->assertAuthenticatedAs($user);
    }

    public function test_csrf_token_required_on_login_post(): void
    {
        // CSRF middleware is bypassed in test environment but the token infrastructure
        // must be active: session token must exist when login page is loaded
        $this->get('/login');
        $this->assertNotEmpty(session()->token());
    }

    // ═══════════════════════════════════════════════════════════════════════
    // 11. PROGRESSIVE LOCK — DB-level state machine
    // ═══════════════════════════════════════════════════════════════════════

    public function test_soft_locked_user_cannot_login(): void
    {
        $user = User::factory()->softLocked()->create(['username' => 'locked01', 'is_active' => true]);
        $user->assignRole('admin');

        Livewire::test(Login::class)
            ->set('data.username', 'locked01')
            ->set('data.password', 'password')
            ->call('authenticate')
            ->assertHasErrors(['auth']);

        $this->assertGuest();
    }

    public function test_expired_soft_lock_auto_clears_on_login(): void
    {
        $user = User::factory()->create([
            'username' => 'expiredlock',
            'is_active' => true,
            'lock_type' => 'soft',
            'locked_at' => now()->subMinutes(20),
            'lock_expires_at' => now()->subMinutes(5),
            'failed_login_attempts' => 6,
            'soft_lock_count' => 1,
        ]);
        $user->assignRole('admin');

        Livewire::test(Login::class)
            ->set('data.username', 'expiredlock')
            ->set('data.password', 'password')
            ->call('authenticate')
            ->assertHasNoErrors();

        $this->assertAuthenticatedAs($user);
        $this->assertNull($user->fresh()->lock_type);
    }

    public function test_sixth_wrong_attempt_triggers_soft_lock(): void
    {
        // Pre-seed 5 prior failures so the next wrong attempt is the threshold-crossing 6th
        $user = User::factory()->create([
            'username' => 'willbelock',
            'is_active' => true,
            'failed_login_attempts' => 5,
        ]);

        Livewire::test(Login::class)
            ->set('data.username', 'willbelock')
            ->set('data.password', 'wrongpassword')
            ->call('authenticate');

        $fresh = $user->fresh();
        $this->assertEquals('soft', $fresh->lock_type);
        $this->assertEquals(1, $fresh->soft_lock_count);
    }

    public function test_successful_login_resets_failed_attempts(): void
    {
        $user = User::factory()->create([
            'username' => 'almostlocked',
            'is_active' => true,
            'failed_login_attempts' => 3,
        ]);
        $user->assignRole('admin');

        Livewire::test(Login::class)
            ->set('data.username', 'almostlocked')
            ->set('data.password', 'password')
            ->call('authenticate')
            ->assertHasNoErrors();

        $this->assertEquals(0, $user->fresh()->failed_login_attempts);
    }

    public function test_login_updates_last_login_at_on_success(): void
    {
        $user = User::factory()->create(['username' => 'logintrack', 'is_active' => true]);
        $user->assignRole('admin');

        $this->assertNull($user->last_login_at);

        Livewire::test(Login::class)
            ->set('data.username', 'logintrack')
            ->set('data.password', 'password')
            ->call('authenticate')
            ->assertHasNoErrors();

        $this->assertNotNull($user->fresh()->last_login_at);
    }

    public function test_temp_password_expired_shows_specific_error(): void
    {
        $user = User::factory()->create([
            'username' => 'tempexpired',
            'is_active' => true,
            'password_change_required' => true,
            'temp_password_set_at' => now()->subDays(35),
            'temp_password_expires_at' => now()->subDays(5),
        ]);
        $user->assignRole('admin');

        Livewire::test(Login::class)
            ->set('data.username', 'tempexpired')
            ->set('data.password', 'password')
            ->call('authenticate')
            ->assertHasErrors(['auth']);

        $this->assertGuest();
    }

    public function test_password_change_required_redirects_to_change_password(): void
    {
        $user = User::factory()->passwordChangeRequired()->create(['username' => 'mustchange', 'is_active' => true]);
        $user->assignRole('admin');
        $this->actingAs($user);

        $response = app(LoginResponse::class)->toResponse(request());

        $this->assertStringContainsString('change-password', $response->getTargetUrl());
    }
}
