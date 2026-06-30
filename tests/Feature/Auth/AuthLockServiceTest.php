<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Services\AuthLockService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthLockServiceTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    private AuthLockService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = app(AuthLockService::class);
    }

    // ── generateTempPassword ──────────────────────────────────────────────

    public function test_generate_temp_password_has_correct_format(): void
    {
        $temp = $this->service->generateTempPassword();

        $this->assertMatchesRegularExpression('/^SIMTMP\d{6}$/', $temp);
    }

    public function test_generate_temp_password_produces_unique_values(): void
    {
        $passwords = array_map(fn () => $this->service->generateTempPassword(), range(1, 20));

        $this->assertCount(20, array_unique($passwords));
    }

    // ── recordFailedAttempt ───────────────────────────────────────────────

    public function test_failed_attempt_increments_counter(): void
    {
        $user = User::factory()->create(['failed_login_attempts' => 0]);

        $this->service->recordFailedAttempt($user);

        $this->assertEquals(1, $user->fresh()->failed_login_attempts);
    }

    public function test_sixth_attempt_triggers_soft_lock(): void
    {
        $user = User::factory()->create(['failed_login_attempts' => 5, 'soft_lock_count' => 0]);

        $this->service->recordFailedAttempt($user);

        $fresh = $user->fresh();
        $this->assertEquals('soft', $fresh->lock_type);
        $this->assertTrue($fresh->lock_expires_at->isFuture());
        $this->assertEquals(1, $fresh->soft_lock_count);
    }

    public function test_soft_lock_expires_in_15_minutes(): void
    {
        $user = User::factory()->create(['failed_login_attempts' => 5]);

        $this->service->recordFailedAttempt($user);

        $expiresAt = $user->fresh()->lock_expires_at;
        $this->assertEqualsWithDelta(15, now()->diffInMinutes($expiresAt), 1);
    }

    // ── isSoftLocked / isHardLocked ───────────────────────────────────────

    public function test_fresh_user_is_not_locked(): void
    {
        $user = User::factory()->create();

        $this->assertFalse($user->isSoftLocked());
        $this->assertFalse($user->isHardLocked());
    }

    public function test_soft_locked_user_with_future_expiry_is_locked(): void
    {
        $user = User::factory()->softLocked()->create();

        $this->assertTrue($user->isSoftLocked());
    }

    public function test_soft_locked_user_with_past_expiry_is_not_locked(): void
    {
        $user = User::factory()->create([
            'lock_type'       => 'soft',
            'lock_expires_at' => now()->subMinutes(1),
        ]);

        $this->assertFalse($user->isSoftLocked());
    }

    // ── resetLock ─────────────────────────────────────────────────────────

    public function test_reset_lock_clears_all_lock_fields(): void
    {
        $user = User::factory()->create([
            'lock_type'             => 'soft',
            'locked_at'             => now(),
            'lock_expires_at'       => now()->addMinutes(10),
            'failed_login_attempts' => 6,
            'soft_lock_count'       => 2,
        ]);

        $this->service->resetLock($user);

        $fresh = $user->fresh();
        $this->assertNull($fresh->lock_type);
        $this->assertNull($fresh->locked_at);
        $this->assertNull($fresh->lock_expires_at);
        $this->assertEquals(0, $fresh->failed_login_attempts);
        $this->assertEquals(0, $fresh->soft_lock_count);
    }

    // ── recordSuccessfulLogin ─────────────────────────────────────────────

    public function test_successful_login_resets_counters_and_sets_last_login(): void
    {
        $user = User::factory()->create([
            'failed_login_attempts' => 3,
            'soft_lock_count'       => 1,
        ]);

        $this->service->recordSuccessfulLogin($user);

        $fresh = $user->fresh();
        $this->assertEquals(0, $fresh->failed_login_attempts);
        $this->assertEquals(0, $fresh->soft_lock_count);
        $this->assertNotNull($fresh->last_login_at);
    }

    // ── resetPassword ─────────────────────────────────────────────────────

    public function test_reset_password_sets_password_change_required(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $user = User::factory()->create();

        $this->service->resetPassword($user, $admin);

        $this->assertTrue($user->fresh()->password_change_required);
    }

    public function test_reset_password_sets_temp_expiry_30_days(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $user = User::factory()->create();

        $this->service->resetPassword($user, $admin);

        $fresh = $user->fresh();
        $this->assertNotNull($fresh->temp_password_expires_at);
        $this->assertEqualsWithDelta(30, now()->diffInDays($fresh->temp_password_expires_at), 1);
    }

    public function test_reset_password_returns_plaintext_temp_password(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $user = User::factory()->create();

        $temp = $this->service->resetPassword($user, $admin);

        $this->assertMatchesRegularExpression('/^SIMTMP\d{6}$/', $temp);
    }

    public function test_reset_password_increments_reset_count(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $user = User::factory()->create(['password_reset_count' => 2]);

        $this->service->resetPassword($user, $admin);

        $this->assertEquals(3, $user->fresh()->password_reset_count);
    }

    public function test_reset_password_clears_lock_state(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $user = User::factory()->softLocked()->create();

        $this->service->resetPassword($user, $admin);

        $fresh = $user->fresh();
        $this->assertNull($fresh->lock_type);
        $this->assertEquals(0, $fresh->failed_login_attempts);
    }

    // ── shouldAlertAdmin ──────────────────────────────────────────────────

    public function test_should_alert_admin_at_third_soft_lock_cycle(): void
    {
        $user = User::factory()->create(['soft_lock_count' => 3]);

        $this->assertTrue($this->service->shouldAlertAdmin($user));
    }

    public function test_should_not_alert_admin_below_threshold(): void
    {
        $user = User::factory()->create(['soft_lock_count' => 2]);

        $this->assertFalse($this->service->shouldAlertAdmin($user));
    }

    // ── hasTempPasswordExpired ────────────────────────────────────────────

    public function test_expired_temp_password_detected(): void
    {
        $user = User::factory()->create([
            'password_change_required' => true,
            'temp_password_set_at'     => now()->subDays(35),
            'temp_password_expires_at' => now()->subDays(5),
        ]);

        $this->assertTrue($user->hasTempPasswordExpired());
    }

    public function test_valid_temp_password_not_expired(): void
    {
        $user = User::factory()->passwordChangeRequired()->create();

        $this->assertFalse($user->hasTempPasswordExpired());
    }
}
