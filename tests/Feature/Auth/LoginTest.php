<?php

namespace Tests\Feature\Auth;

use App\Filament\Pages\Auth\Login;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;
use Tests\TestCase;

class LoginTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    protected function setUp(): void
    {
        parent::setUp();
        // Rate limiter pakai array cache — clear antar test agar tidak accumulate
        RateLimiter::clear('livewire-rate-limiter:'.sha1(Login::class.'|authenticate|127.0.0.1'));
    }

    // ── 3.1  Login via username, bukan email ─────────────────────────────────

    public function test_can_login_with_username_and_password(): void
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

    public function test_login_fails_with_wrong_password(): void
    {
        User::factory()->create(['username' => 'perawat01']);

        Livewire::test(Login::class)
            ->set('data.username', 'perawat01')
            ->set('data.password', 'salah')
            ->call('authenticate')
            ->assertHasErrors(['data.username']);

        $this->assertGuest();
    }

    public function test_login_fails_when_username_not_found(): void
    {
        Livewire::test(Login::class)
            ->set('data.username', 'tidakada')
            ->set('data.password', 'password')
            ->call('authenticate')
            ->assertHasErrors(['data.username']);

        $this->assertGuest();
    }

    // ── 3.1 (lanjut) Inactive user diblokir ──────────────────────────────────

    public function test_inactive_user_cannot_login(): void
    {
        $user = User::factory()->inactive()->create(['username' => 'nonaktif']);
        $user->assignRole('unit_operator');

        Livewire::test(Login::class)
            ->set('data.username', 'nonaktif')
            ->set('data.password', 'password')
            ->call('authenticate')
            ->assertHasErrors(['data.username']);

        $this->assertGuest();
    }

    // ── 3.2  Rate limiting: 5x gagal → lock 10 menit ─────────────────────────

    public function test_rate_limit_blocks_on_6th_failed_attempt(): void
    {
        // Pre-seed rate limiter ke 5 hit (exhausted).
        // Key format: sha1(ClassName|methodName|ip) — dikonfirmasi oleh test decay di bawah.
        $key = 'livewire-rate-limiter:'.sha1(Login::class.'|authenticate|127.0.0.1');
        for ($i = 0; $i < 5; $i++) {
            RateLimiter::hit($key, 600);
        }

        // Percobaan berikutnya harus diblokir — bukan ValidationException form
        Livewire::test(Login::class)
            ->set('data.username', 'tidakada')
            ->set('data.password', 'salah')
            ->call('authenticate')
            ->assertHasNoErrors()  // tidak ada error form — di-block sebelum auth check
            ->assertNoRedirect();  // tidak berhasil login
    }

    public function test_rate_limit_decay_is_10_minutes(): void
    {
        // Verifikasi decay key menyimpan waktu ~600 detik (10 menit), bukan default 60 detik
        $component = Livewire::test(Login::class);

        for ($i = 0; $i < 5; $i++) {
            $component
                ->set('data.username', 'x')
                ->set('data.password', 'y')
                ->call('authenticate');
        }

        // Key yang dipakai adalah sha1 dari component|method|ip
        $key = 'livewire-rate-limiter:'.sha1(Login::class.'|authenticate|127.0.0.1');

        // Decay harus mendekati 600 detik (10 menit), bukan 60 detik (default)
        $this->assertGreaterThan(540, RateLimiter::availableIn($key));
    }
}
