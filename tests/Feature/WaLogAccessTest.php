<?php

namespace Tests\Feature;

use App\Filament\Admin\Pages\AdminHome;
use App\Filament\Admin\Pages\WaNotificationLog as AdminWaLog;
use App\Filament\Unit\Pages\WaNotificationLog as UnitWaLog;
use App\Models\Unit;
use App\Models\User;
use App\Models\WaSendLog;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Log WA hanya untuk admin (termasuk superadmin): menu disembunyikan dan URL
 * langsung tidak bisa dibuka oleh role lain.
 *
 * Salah panel dialihkan ke "/" oleh FilamentAuthenticate (bukan 403), dan harus
 * diuji sebelum ada halaman Livewire yang dirender di test yang sama.
 */
class WaLogAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        Notification::fake();
        Http::preventStrayRequests();
        Http::fake();
    }

    private function userWithRole(string $role, bool $superadmin = false): User
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole($role);
        $user->forceFill(['is_superadmin' => $superadmin])->save();
        $user->units()->attach(Unit::factory()->create());

        return $user;
    }

    public static function adminProvider(): array
    {
        return ['admin' => [false], 'superadmin' => [true]];
    }

    #[DataProvider('adminProvider')]
    public function test_admin_melihat_menu_dan_membuka_log_wa(bool $superadmin): void
    {
        $user = $this->userWithRole('admin', $superadmin);

        $this->actingAs($user)->get('/admin')
            ->assertOk()
            ->assertSee('/admin/wa-notification-log', false);
        $this->actingAs($user)->get('/admin/wa-notification-log')->assertOk();
    }

    public function test_manajemen_tidak_melihat_menu_dan_url_ditolak(): void
    {
        $user = $this->userWithRole('manajemen');

        $this->actingAs($user)->get('/unit/wa-notification-log')->assertRedirect('/');
        $this->actingAs($user)->get('/admin/wa-notification-log')->assertForbidden();
        $this->actingAs($user)->get('/admin')
            ->assertOk()
            ->assertDontSee('wa-notification-log', false);
    }

    public static function unitRoleProvider(): array
    {
        return [
            'pengisi data' => ['pengisi_data_unit'],
            'penanggung jawab' => ['penanggungjawab_unit'],
        ];
    }

    #[DataProvider('unitRoleProvider')]
    public function test_role_unit_tidak_melihat_menu_dan_url_ditolak(string $role): void
    {
        $user = $this->userWithRole($role);

        $this->actingAs($user)->get('/admin/wa-notification-log')->assertRedirect('/');
        $this->actingAs($user)->get('/unit/wa-notification-log')->assertForbidden();
        $this->actingAs($user)->get('/unit/input-harian')
            ->assertOk()
            ->assertDontSee('wa-notification-log', false);

        Filament::setCurrentPanel(Filament::getPanel('unit'));
        Livewire::actingAs($user)->test(UnitWaLog::class)->assertForbidden();
        $this->assertFalse(AdminWaLog::canAccess());
    }

    public function test_kartu_backlog_wa_di_beranda_hanya_untuk_admin(): void
    {
        WaSendLog::factory()->create(['status' => 'held', 'sent_at' => null]);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $titlesFor = fn (User $user) => collect(
            Livewire::actingAs($user)->test(AdminHome::class)->get('triageItems')
        )->pluck('title');

        $this->assertContains('Notifikasi WA butuh tindakan', $titlesFor($this->userWithRole('admin')));
        $this->assertNotContains('Notifikasi WA butuh tindakan', $titlesFor($this->userWithRole('manajemen')));
    }
}
