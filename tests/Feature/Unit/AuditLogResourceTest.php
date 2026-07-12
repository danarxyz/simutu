<?php

namespace Tests\Feature\Unit;

use App\Filament\Unit\Resources\AuditLogResource;
use App\Filament\Unit\Resources\AuditLogResource\Pages\ListAuditLogs;
use App\Models\Book;
use App\Models\BookIndicator;
use App\Models\DailyInput;
use App\Models\Indicator;
use App\Models\IndicatorUnitMapping;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class AuditLogResourceTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    private Unit $unit;

    private User $manager;

    private User $operator;

    protected function setUp(): void
    {
        parent::setUp();

        $this->unit = Unit::factory()->create();

        $this->manager = User::factory()->create(['is_active' => true]);
        $this->manager->assignRole('penanggungjawab_unit');
        $this->manager->units()->attach($this->unit);

        $this->operator = User::factory()->create(['is_active' => true]);
        $this->operator->assignRole('pengisi_data_unit');
        $this->operator->units()->attach($this->unit);

        Filament::setCurrentPanel(Filament::getPanel('unit'));
    }

    private function scaffoldMapping(Unit $unit): IndicatorUnitMapping
    {
        $indicator = Indicator::factory()->create();
        $book = Book::factory()->create(['year' => now()->year, 'status' => 'active']);
        $bi = BookIndicator::create([
            'book_id' => $book->id,
            'indicator_id' => $indicator->id,
            'snapshot_data' => $indicator->toArray(),
        ]);

        return IndicatorUnitMapping::create([
            'book_indicator_id' => $bi->id,
            'unit_id' => $unit->id,
        ]);
    }

    private function createDailyInputLog(IndicatorUnitMapping $mapping, User $causer): void
    {
        // LogsActivity trait on DailyInput auto-creates the activity log on create
        DailyInput::create([
            'mapping_id' => $mapping->id,
            'entered_by' => $causer->id,
            'input_date' => now()->toDateString(),
            'numerator_value' => 8,
            'denominator_value' => 10,
        ]);
    }

    // ─── Access ──────────────────────────────────────────────────────────────

    public function test_unit_manager_dapat_akses(): void
    {
        $this->actingAs($this->manager);
        $this->assertTrue(AuditLogResource::canAccess());
    }

    public function test_unit_operator_tidak_dapat_akses(): void
    {
        $this->actingAs($this->operator);
        $this->assertFalse(AuditLogResource::canAccess());
    }

    public function test_render_tanpa_crash(): void
    {
        $this->actingAs($this->manager);
        Livewire::test(ListAuditLogs::class)->assertSuccessful();
    }

    // ─── Read-only ───────────────────────────────────────────────────────────

    public function test_tidak_bisa_create(): void
    {
        $this->assertFalse(AuditLogResource::canCreate());
    }

    public function test_tidak_bisa_delete_any(): void
    {
        $this->assertFalse(AuditLogResource::canDeleteAny());
    }

    public function test_tidak_bisa_edit(): void
    {
        $activity = activity('model')->log('test');
        $this->assertFalse(AuditLogResource::canEdit($activity));
    }

    public function test_tidak_bisa_delete(): void
    {
        $activity = activity('model')->log('test');
        $this->assertFalse(AuditLogResource::canDelete($activity));
    }

    // ─── Unit scoping ────────────────────────────────────────────────────────

    public function test_tampilkan_log_dari_daily_input_unit_sendiri(): void
    {
        $mapping = $this->scaffoldMapping($this->unit);
        $this->createDailyInputLog($mapping, $this->manager);

        $this->actingAs($this->manager);
        Livewire::test(ListAuditLogs::class)
            // +1 for the SubmissionPeriod created by IndicatorUnitMappingObserver (ADR-022)
            ->assertCountTableRecords(2);
    }

    public function test_tidak_tampilkan_log_dari_unit_lain(): void
    {
        $otherUnit = Unit::factory()->create();
        $otherMapping = $this->scaffoldMapping($otherUnit);
        $otherUser = User::factory()->create();

        $this->createDailyInputLog($otherMapping, $otherUser);

        $this->actingAs($this->manager);
        Livewire::test(ListAuditLogs::class)
            ->assertCountTableRecords(0);
    }

    public function test_unit_manager_dengan_dua_unit_lihat_log_keduanya(): void
    {
        $unit2 = Unit::factory()->create();
        $this->manager->units()->attach($unit2);

        $mapping1 = $this->scaffoldMapping($this->unit);
        $mapping2 = $this->scaffoldMapping($unit2);

        $this->createDailyInputLog($mapping1, $this->manager);
        $this->createDailyInputLog($mapping2, $this->manager);

        $this->actingAs($this->manager);
        Livewire::test(ListAuditLogs::class)
            // +1 for the SubmissionPeriod created by IndicatorUnitMappingObserver (ADR-022);
            // only mapping1's period is created because ensureForUnit() resolves to the
            // first active book, and mapping2's book isn't that one in this fixture.
            ->assertCountTableRecords(3);
    }

    public function test_label_diff_menggunakan_terminologi_pengguna(): void
    {
        $method = new \ReflectionMethod(AuditLogResource::class, 'diffFieldLabel');

        $this->assertSame('Pembilang', $method->invoke(null, 'numerator_value'));
        $this->assertSame('Penyebut', $method->invoke(null, 'denominator_value'));
        $this->assertSame('Diinput oleh', $method->invoke(null, 'entered_by'));
    }
}
