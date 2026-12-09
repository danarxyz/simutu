<?php

namespace Tests\Feature\Admin;

use App\Filament\Admin\Pages\WaNotificationLog;
use App\Filament\Admin\Widgets\WaActionZoneWidget;
use App\Filament\Admin\Widgets\WaHealthStripWidget;
use App\Filament\Admin\Widgets\WaProblemRecipientsWidget;
use App\Filament\Admin\Widgets\WaTrafficChartWidget;
use App\Models\User;
use App\Models\WaSendLog;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Widget WhatsApp serta kirim ulang/batal memeriksa role admin di setiap request. */
class WaAdminGuardTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        Http::preventStrayRequests();
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $this->admin = User::factory()->create(['is_active' => true]);
        $this->admin->assignRole('admin');
        $this->actingAs($this->admin);
    }

    private function downgrade(): void
    {
        $this->admin->syncRoles(['manajemen']);
    }

    private function log(string $status): WaSendLog
    {
        return WaSendLog::factory()->create([
            'status' => $status,
            'error_message' => $status === 'failed' ? 'timeout' : null,
            'recipient_phone' => '6280000000000',
            'message_sent' => 'pesan uji',
            'provider_message_id' => null,
        ]);
    }

    /** @return array<string, array{0: class-string}> */
    public static function widgets(): array
    {
        return [
            'zona aksi' => [WaActionZoneWidget::class],
            'kesehatan' => [WaHealthStripWidget::class],
            'penerima bermasalah' => [WaProblemRecipientsWidget::class],
            'lalu lintas' => [WaTrafficChartWidget::class],
        ];
    }

    #[DataProvider('widgets')]
    public function test_widget_tab_lama_ditolak_setelah_role_diturunkan(string $widget): void
    {
        $component = Livewire::test($widget)->assertSuccessful();

        $this->downgrade();

        $component->call('$refresh')->assertForbidden();
        $this->assertFalse($widget::canView());
    }

    #[DataProvider('widgets')]
    public function test_widget_tetap_tampil_untuk_admin(string $widget): void
    {
        Livewire::test($widget)->assertSuccessful()->call('$refresh')->assertSuccessful();

        $this->assertTrue($widget::canView());
    }

    public function test_batalkan_semua_dari_tab_lama_tidak_mengubah_pesan(): void
    {
        $log = $this->log('held');
        $component = Livewire::test(WaActionZoneWidget::class)->call('mountAction', 'cancelHeld');

        $this->downgrade();
        $component->call('callMountedAction');

        $this->assertSame('held', $log->fresh()->status);
    }

    public function test_kirim_ulang_dari_tab_lama_tidak_mengantrekan_apa_pun(): void
    {
        $this->log('failed');
        $component = Livewire::test(WaActionZoneWidget::class)->call('mountAction', 'retryFailed');

        $this->downgrade();
        $component->call('callMountedAction');

        Queue::assertNothingPushed();
    }

    /** @return array<string, array{0: string, 1: string}> */
    public static function rowActions(): array
    {
        return [
            'kirim ulang' => ['retry', 'failed'],
            'batalkan' => ['cancel', 'pending'],
        ];
    }

    #[DataProvider('rowActions')]
    public function test_aksi_baris_dari_tab_lama_ditolak(string $action, string $status): void
    {
        $log = $this->log($status);
        $page = Livewire::test(WaNotificationLog::class)->mountTableAction($action, $log);

        $this->downgrade();
        $page->call('callMountedAction');

        $this->assertSame($status, $log->fresh()->status);
        Queue::assertNothingPushed();
    }

    /** @return array<string, array{0: string, 1: string}> */
    public static function bulkActions(): array
    {
        return [
            'kirim ulang massal' => ['retrySafe', 'failed'],
            'batalkan massal' => ['cancelBulk', 'pending'],
        ];
    }

    #[DataProvider('bulkActions')]
    public function test_aksi_massal_dari_tab_lama_ditolak(string $action, string $status): void
    {
        $log = $this->log($status);
        $page = Livewire::test(WaNotificationLog::class)->mountTableBulkAction($action, [$log]);

        $this->downgrade();
        $page->call('callMountedAction');

        $this->assertSame($status, $log->fresh()->status);
        Queue::assertNothingPushed();
    }

    public function test_admin_tetap_bisa_membatalkan_dan_mengirim_ulang(): void
    {
        $pending = $this->log('pending');
        $failed = $this->log('failed');
        $held = $this->log('held');

        Livewire::test(WaNotificationLog::class)
            ->callTableAction('cancel', $pending)
            ->callTableAction('retry', $failed)
            ->callTableBulkAction('retrySafe', [$failed]);
        Livewire::test(WaActionZoneWidget::class)->callAction('cancelHeld');

        $this->assertSame('cancelled', $pending->fresh()->status);
        $this->assertSame('cancelled', $held->fresh()->status);
        Queue::assertCount(2);
    }

    public function test_admin_tetap_bisa_membatalkan_massal(): void
    {
        $log = $this->log('pending');

        Livewire::test(WaNotificationLog::class)->callTableBulkAction('cancelBulk', [$log]);

        $this->assertSame('cancelled', $log->fresh()->status);
    }
}
