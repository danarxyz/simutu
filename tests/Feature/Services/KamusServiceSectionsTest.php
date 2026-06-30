<?php

namespace Tests\Feature\Services;

use App\Models\Book;
use App\Models\BookIndicator;
use App\Models\Indicator;
use App\Models\IndicatorUnitMapping;
use App\Models\Unit;
use App\Services\KamusService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class KamusServiceSectionsTest extends TestCase
{
    use RefreshDatabase;

    private KamusService $service;

    private Book $book;

    private Unit $unit;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = app(KamusService::class);
        $this->book = Book::factory()->create(['status' => 'draft', 'year' => 2026]);
        $this->unit = Unit::factory()->create(['is_active' => true]);
    }

    private function createIndicatorInBook(string $layer, bool $withUnitMapping = false): array
    {
        $indicator = Indicator::factory()->create(['layer' => $layer]);
        $bi = BookIndicator::create([
            'book_id' => $this->book->id,
            'indicator_id' => $indicator->id,
            'snapshot_data' => $indicator->toArray(),
        ]);

        if ($withUnitMapping) {
            IndicatorUnitMapping::factory()->create([
                'book_indicator_id' => $bi->id,
                'unit_id' => $this->unit->id,
                'is_active' => true,
            ]);
        }

        return [$indicator, $bi];
    }

    public function test_build_rs_data_returns_all_layers(): void
    {
        $this->createIndicatorInBook('nasional');
        $this->createIndicatorInBook('prioritas_rs');
        $this->createIndicatorInBook('prioritas_unit', withUnitMapping: true);

        $data = $this->service->buildRsData($this->book);

        $this->assertNotEmpty($data['inm']);
        $this->assertNotEmpty($data['imp_rs']);
        $this->assertNotEmpty($data['imp_unit']);
    }

    public function test_build_rs_data_groups_imp_unit_by_unit_name(): void
    {
        $unit2 = Unit::factory()->create(['is_active' => true, 'name' => 'Unit Zebra']);

        $indicator = Indicator::factory()->create(['layer' => 'prioritas_unit']);
        $bi = BookIndicator::create([
            'book_id' => $this->book->id,
            'indicator_id' => $indicator->id,
            'snapshot_data' => $indicator->toArray(),
        ]);
        IndicatorUnitMapping::factory()->create([
            'book_indicator_id' => $bi->id,
            'unit_id' => $this->unit->id,
            'is_active' => true,
        ]);
        IndicatorUnitMapping::factory()->create([
            'book_indicator_id' => $bi->id,
            'unit_id' => $unit2->id,
            'is_active' => true,
        ]);

        $data = $this->service->buildRsData($this->book);

        $this->assertArrayHasKey($this->unit->name, $data['imp_unit']);
        $this->assertArrayHasKey('Unit Zebra', $data['imp_unit']);
    }

    public function test_build_rs_data_puts_unmapped_prioritas_unit_in_belum_dipetakan(): void
    {
        $this->createIndicatorInBook('prioritas_unit', withUnitMapping: false);

        $data = $this->service->buildRsData($this->book);

        $this->assertArrayHasKey('Belum Dipetakan', $data['imp_unit']);
    }

    public function test_build_unit_data_only_returns_indicators_mapped_to_unit(): void
    {
        // Create indicators WITH mapping to this unit
        $this->createIndicatorInBook('nasional', withUnitMapping: true);
        $this->createIndicatorInBook('prioritas_rs', withUnitMapping: true);
        $this->createIndicatorInBook('prioritas_unit', withUnitMapping: true);
        $this->createIndicatorInBook('unit', withUnitMapping: true);

        // Create indicator WITHOUT mapping — should not appear
        $this->createIndicatorInBook('nasional', withUnitMapping: false);

        $data = $this->service->buildUnitData($this->book, $this->unit);

        $this->assertCount(1, $data['inm']);
        $this->assertCount(1, $data['imp_rs']);
        $this->assertCount(1, $data['imp_unit']);
        $this->assertCount(1, $data['unit_indicators']);
    }

    public function test_build_unit_data_without_mapping_returns_empty_collections(): void
    {
        // Create indicators WITHOUT mapping to this unit
        $this->createIndicatorInBook('nasional', withUnitMapping: false);
        $this->createIndicatorInBook('prioritas_rs', withUnitMapping: false);
        $this->createIndicatorInBook('unit', withUnitMapping: false);

        $data = $this->service->buildUnitData($this->book, $this->unit);

        $this->assertEmpty($data['inm']);
        $this->assertEmpty($data['imp_rs']);
        $this->assertEmpty($data['unit_indicators']);
    }
}
