<?php

namespace Tests\Feature\Admin;

use App\Enums\ExportStatus;
use App\Filament\Admin\Pages\ExportHistory;
use App\Models\Export;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ExportHistoryPollingTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['is_active' => true]);
        $this->admin->assignRole('admin');

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($this->admin);
    }

    public function test_judul_halaman_berbahasa_indonesia(): void
    {
        $this->assertSame('Riwayat Ekspor', (new ExportHistory)->getTitle());
    }

    public function test_tanpa_export_diproses_halaman_tidak_polling(): void
    {
        Export::factory()->create(['user_id' => $this->admin->id, 'status' => ExportStatus::Ready]);

        Livewire::test(ExportHistory::class)->assertDontSeeHtml('wire:poll');
    }

    public function test_hanya_satu_poller_dan_berhenti_setelah_selesai(): void
    {
        $export = Export::factory()->create(['user_id' => $this->admin->id, 'status' => ExportStatus::Processing]);

        $component = Livewire::test(ExportHistory::class)->assertSeeHtml('wire:poll.5s="polling"');

        $this->assertSame(1, substr_count($component->html(), 'wire:poll'));

        $export->update(['status' => ExportStatus::Ready]);

        $component->call('polling')->assertNotified()->assertDontSeeHtml('wire:poll');
    }
}
