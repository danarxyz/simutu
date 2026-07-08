<?php

namespace Tests\Feature\Admin;

use App\Filament\Admin\Resources\UnitResource\Pages\CreateUnit;
use App\Filament\Admin\Resources\UnitResource\Pages\EditUnit;
use App\Models\Book;
use App\Models\BookIndicator;
use App\Models\Indicator;
use App\Models\IndicatorUnitMapping;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class UnitActivationGuardTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    protected function setUp(): void
    {
        parent::setUp();
        $admin = User::factory()->create(['is_active' => true]);
        $admin->assignRole('admin');
        $this->actingAs($admin);
    }

    private function mapUnitToActiveBook(Unit $unit): void
    {
        $book = Book::factory()->active()->create();
        $indicator = Indicator::factory()->create();
        $bookIndicator = BookIndicator::create([
            'book_id' => $book->id,
            'indicator_id' => $indicator->id,
            'snapshot_data' => $indicator->toArray(),
        ]);

        IndicatorUnitMapping::withoutGlobalScopes()->create([
            'book_indicator_id' => $bookIndicator->id,
            'unit_id' => $unit->id,
        ]);
    }

    public function test_newly_created_unit_is_inactive_by_default(): void
    {
        Livewire::test(CreateUnit::class)
            ->set('data.name', 'Rawat Jalan Baru')
            ->set('data.code', 'RAJAL-2')
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('units', ['code' => 'RAJAL-2', 'is_active' => false]);
    }

    public function test_cannot_activate_unit_without_indicators(): void
    {
        $unit = Unit::factory()->create(['is_active' => false]);

        Livewire::test(EditUnit::class, ['record' => $unit->getRouteKey()])
            ->callAction('toggleActive')
            ->assertNotified();

        $this->assertDatabaseHas('units', ['id' => $unit->id, 'is_active' => false]);
    }

    public function test_cannot_activate_unit_with_indicators_but_without_pic(): void
    {
        $unit = Unit::factory()->create(['is_active' => false]);
        $this->mapUnitToActiveBook($unit);

        Livewire::test(EditUnit::class, ['record' => $unit->getRouteKey()])
            ->callAction('toggleActive')
            ->assertNotified();

        $this->assertDatabaseHas('units', ['id' => $unit->id, 'is_active' => false]);
    }

    public function test_cannot_activate_unit_with_pic_but_without_indicators(): void
    {
        $pic = User::factory()->create(['is_active' => true]);
        $pic->assignRole('penanggungjawab_unit');
        $unit = Unit::factory()->create(['is_active' => false, 'pic_user_id' => $pic->id]);

        Livewire::test(EditUnit::class, ['record' => $unit->getRouteKey()])
            ->callAction('toggleActive')
            ->assertNotified();

        $this->assertDatabaseHas('units', ['id' => $unit->id, 'is_active' => false]);
    }

    public function test_can_activate_unit_with_indicators_and_pic(): void
    {
        $pic = User::factory()->create(['is_active' => true]);
        $pic->assignRole('penanggungjawab_unit');
        $unit = Unit::factory()->create(['is_active' => false, 'pic_user_id' => $pic->id]);
        $this->mapUnitToActiveBook($unit);

        Livewire::test(EditUnit::class, ['record' => $unit->getRouteKey()])
            ->callAction('toggleActive')
            ->assertNotified();

        $this->assertDatabaseHas('units', ['id' => $unit->id, 'is_active' => true]);
    }

    public function test_can_deactivate_an_active_unit_regardless_of_indicators(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);

        Livewire::test(EditUnit::class, ['record' => $unit->getRouteKey()])
            ->callAction('toggleActive')
            ->assertNotified();

        $this->assertDatabaseHas('units', ['id' => $unit->id, 'is_active' => false]);
    }
}
