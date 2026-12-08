<?php

namespace Tests\Feature\Principles;

use App\Filament\Admin\Pages\FiguraMutu as AdminFiguraMutu;
use App\Models\Book;
use App\Models\BookIndicator;
use App\Models\Indicator;
use App\Models\IndicatorUnitMapping;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Buku tahun lama boleh punya indikator tanpa target (tidak ada sumber dokumennya).
 * Target kosong itu harus tetap kosong di setiap layar, bukan diam-diam diganti
 * target master, yang berisi target tahun berjalan (ADR-008).
 */
class EmptyBookTargetTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    private function indicator(): Indicator
    {
        return Indicator::factory()->create([
            'target_pencapaian' => 80.00,
            'target_type' => 'maximize',
        ]);
    }

    public function test_target_null_di_snapshot_tidak_diganti_target_master(): void
    {
        $indicator = $this->indicator();
        $snapshot = array_merge($indicator->toArray(), ['target_pencapaian' => null]);

        $this->assertSame(
            ['target' => null, 'target_type' => 'maximize'],
            BookIndicator::resolveTarget($snapshot, $indicator),
        );
    }

    public function test_target_snapshot_menang_atas_master(): void
    {
        $indicator = $this->indicator();
        $snapshot = array_merge($indicator->toArray(), ['target_pencapaian' => 4.3, 'target_type' => 'minimize']);

        $this->assertSame(
            ['target' => 4.3, 'target_type' => 'minimize'],
            BookIndicator::resolveTarget($snapshot, $indicator),
        );
    }

    public function test_snapshot_lama_tanpa_kunci_target_jatuh_ke_master(): void
    {
        $indicator = $this->indicator();

        $this->assertSame(
            ['target' => 80.0, 'target_type' => 'maximize'],
            BookIndicator::resolveTarget(['judul_indikator' => 'x'], $indicator),
        );
        $this->assertSame(
            ['target' => 80.0, 'target_type' => 'maximize'],
            BookIndicator::resolveTarget(null, $indicator),
        );
    }

    public function test_figura_mutu_menampilkan_target_kosong_untuk_buku_lama(): void
    {
        $indicator = $this->indicator();
        $unit = Unit::factory()->create();
        $book = Book::factory()->create(['year' => 2021, 'status' => 'archived']);
        $bookIndicator = BookIndicator::create([
            'book_id' => $book->id,
            'indicator_id' => $indicator->id,
            'snapshot_data' => array_merge($indicator->toArray(), ['target_pencapaian' => null]),
        ]);
        IndicatorUnitMapping::create(['book_indicator_id' => $bookIndicator->id, 'unit_id' => $unit->id]);

        $admin = User::factory()->create(['is_active' => true]);
        $admin->assignRole('admin');
        $this->actingAs($admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $rows = Livewire::test(AdminFiguraMutu::class)
            ->set('selectedUnitId', $unit->id)
            ->set('selectedYear', 2021)
            ->instance()
            ->indicatorRows();

        $this->assertCount(1, $rows);
        $this->assertNull($rows[0]['target']);
    }
}
