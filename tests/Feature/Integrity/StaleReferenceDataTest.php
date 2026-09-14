<?php

namespace Tests\Feature\Integrity;

use App\Enums\SettingKey;
use App\Filament\Admin\Pages\FiguraMutu;
use App\Models\Book;
use App\Models\BookIndicator;
use App\Models\Indicator;
use App\Models\IndicatorUnitMapping;
use App\Models\Setting;
use App\Models\SignatureRole;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Reference data that is cached or resolved by precedence. Every case here
 * produced the same symptom in the field: data was entered correctly but the
 * screen kept showing the old value, so the app looked like it had ignored
 * the change.
 */
class StaleReferenceDataTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    private function mapIndicatorToUnit(Unit $unit, Indicator $indicator, int $year): IndicatorUnitMapping
    {
        $book = Book::factory()->create(['year' => $year]);
        $bookIndicator = BookIndicator::create([
            'book_id' => $book->id,
            'indicator_id' => $indicator->id,
            'snapshot_data' => [],
        ]);

        return IndicatorUnitMapping::factory()->create([
            'unit_id' => $unit->id,
            'book_indicator_id' => $bookIndicator->id,
        ]);
    }

    /**
     * A book missing from this list makes its whole year unreachable: the Tahun
     * dropdown omits it and ValidatesReportFilters rejects it outright.
     */
    public function test_a_newly_created_book_appears_in_the_year_list_immediately(): void
    {
        Book::factory()->create(['year' => 2030]);
        $this->assertContains(2030, array_map('intval', array_values(Book::availableYears())));

        Book::factory()->create(['year' => 2031]);
        $this->assertContains(
            2031,
            array_map('intval', array_values(Book::availableYears())),
            'A book created after the year list was cached must still be selectable.'
        );
    }

    public function test_a_deleted_book_disappears_from_the_year_list_immediately(): void
    {
        $book = Book::factory()->create(['year' => 2032]);
        $this->assertContains(2032, array_map('intval', array_values(Book::availableYears())));

        $book->delete();

        $this->assertNotContains(2032, array_map('intval', array_values(Book::availableYears())));
    }

    /**
     * Figura caches indicator wording and targets per unit for an hour. Fixing a
     * typo used to leave the old text on screen and in the downloaded PDF.
     */
    public function test_editing_an_indicator_refreshes_the_figura_rows_of_every_mapped_unit(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        $indicator = Indicator::factory()->create(['judul_indikator' => 'Judul Lama']);
        $this->mapIndicatorToUnit($unit, $indicator, 2030);

        $admin = User::factory()->create(['is_active' => true]);
        $admin->assignRole('admin');
        $this->actingAs($admin);
        Filament::setCurrentPanel('admin');

        $page = Livewire::test(FiguraMutu::class);
        $page->set('selectedUnitId', $unit->id)->set('selectedYear', 2030);
        $this->assertSame('Judul Lama', $page->instance()->indicatorRows()[0]['judul']);

        $indicator->update(['judul_indikator' => 'Judul Baru']);

        $fresh = Livewire::test(FiguraMutu::class);
        $fresh->set('selectedUnitId', $unit->id)->set('selectedYear', 2030);

        $this->assertSame(
            'Judul Baru',
            $fresh->instance()->indicatorRows()[0]['judul'],
            'A corrected indicator title must not stay stale in Figura.'
        );
    }

    public function test_changing_an_indicator_target_refreshes_figura_rows(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        $indicator = Indicator::factory()->create(['target_pencapaian' => 80]);
        $this->mapIndicatorToUnit($unit, $indicator, 2030);

        $admin = User::factory()->create(['is_active' => true]);
        $admin->assignRole('admin');
        $this->actingAs($admin);
        Filament::setCurrentPanel('admin');

        $page = Livewire::test(FiguraMutu::class);
        $page->set('selectedUnitId', $unit->id)->set('selectedYear', 2030);
        $this->assertSame(80.0, $page->instance()->indicatorRows()[0]['target']);

        $indicator->update(['target_pencapaian' => 95]);

        $fresh = Livewire::test(FiguraMutu::class);
        $fresh->set('selectedUnitId', $unit->id)->set('selectedYear', 2030);

        $this->assertSame(95.0, $fresh->instance()->indicatorRows()[0]['target']);
    }

    /**
     * Uniqueness is only (slot, applies_to), so the same slot can exist as both
     * a type-specific row and the catch-all "all". ExportSignature is keyed on
     * (export_id, slot), so returning both made the winner depend on row order.
     */
    public function test_a_type_specific_signature_slot_overrides_the_catch_all(): void
    {
        $direktur = User::factory()->create(['signature_path' => 'signatures/direktur.png']);
        $komite = User::factory()->create(['signature_path' => 'signatures/komite.png']);

        SignatureRole::create([
            'slot' => 'mengetahui',
            'user_id' => $direktur->id,
            'label_jabatan' => 'Direktur',
            'sort_order' => 0,
            'applies_to' => 'all',
        ]);

        SignatureRole::create([
            'slot' => 'mengetahui',
            'user_id' => $komite->id,
            'label_jabatan' => 'Ketua Komite Mutu',
            'sort_order' => 0,
            'applies_to' => 'kamus_rs',
        ]);

        $roles = SignatureRole::forExportType('kamus_rs');

        $this->assertCount(1, $roles->where('slot', 'mengetahui'), 'A slot must resolve to exactly one signer.');
        $this->assertSame($komite->id, $roles->firstWhere('slot', 'mengetahui')->user_id);
    }

    public function test_the_catch_all_slot_is_used_when_no_type_specific_slot_exists(): void
    {
        $direktur = User::factory()->create(['signature_path' => 'signatures/direktur.png']);

        SignatureRole::create([
            'slot' => 'mengetahui',
            'user_id' => $direktur->id,
            'label_jabatan' => 'Direktur',
            'sort_order' => 0,
            'applies_to' => 'all',
        ]);

        $roles = SignatureRole::forExportType('kamus_rs');

        $this->assertCount(1, $roles);
        $this->assertSame($direktur->id, $roles->first()->user_id);
    }

    public function test_signature_slots_stay_ordered_by_sort_order(): void
    {
        $user = User::factory()->create(['signature_path' => 'signatures/a.png']);

        foreach ([['verifikasi', 2], ['disusun_oleh', 0], ['mengetahui', 1]] as [$slot, $order]) {
            SignatureRole::create([
                'slot' => $slot,
                'user_id' => $user->id,
                'label_jabatan' => ucfirst($slot),
                'sort_order' => $order,
                'applies_to' => 'all',
            ]);
        }

        $this->assertSame(
            ['disusun_oleh', 'mengetahui', 'verifikasi'],
            SignatureRole::forExportType('kamus_rs')->pluck('slot')->all()
        );
    }

    /**
     * The background lives on the private disk; the public disk needs a
     * public/storage symlink that does not exist in the production image, so a
     * background stored there rendered as a broken image.
     */
    public function test_figura_background_survives_a_settings_round_trip(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('figura-mutu/bg.png', 'PNGDATA');

        Setting::create([
            'key' => SettingKey::FiguraMutuBg->value,
            'value' => 'figura-mutu/bg.png',
            'description' => 'Background image untuk Figura Mutu PDF',
        ]);

        $this->assertStringContainsString(base64_encode('PNGDATA'), (string) FiguraMutu::backgroundDataUri());
    }
}
