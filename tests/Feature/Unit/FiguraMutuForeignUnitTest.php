<?php

namespace Tests\Feature\Unit;

use App\Filament\Unit\Pages\FiguraMutu;
use App\Models\Book;
use App\Models\BookIndicator;
use App\Models\Indicator;
use App\Models\IndicatorUnitMapping;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Support\AssertsNotifiedMessage;
use Tests\TestCase;

/** ?unit= unit lain tidak boleh membocorkan nama unit atau ada tidaknya indikator. */
class FiguraMutuForeignUnitTest extends TestCase
{
    use AssertsNotifiedMessage;
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    private Unit $own;

    private Unit $foreign;

    protected function setUp(): void
    {
        parent::setUp();

        $this->own = Unit::factory()->create(['name' => 'Unit Milik Saya']);
        $this->foreign = Unit::factory()->create(['name' => 'Unit Asing Rahasia']);

        $book = Book::create(['year' => now()->year, 'title' => 'Buku', 'status' => 'active']);
        $indicator = Indicator::factory()->create(['layer' => 'unit', 'judul_indikator' => 'Indikator Asing Rahasia']);
        $bookIndicator = BookIndicator::create([
            'book_id' => $book->id,
            'indicator_id' => $indicator->id,
            'snapshot_data' => $indicator->fresh()->toArray(),
        ]);
        IndicatorUnitMapping::create(['book_indicator_id' => $bookIndicator->id, 'unit_id' => $this->foreign->id]);

        $manager = User::factory()->create(['is_active' => true]);
        $manager->assignRole('penanggungjawab_unit');
        $manager->units()->attach($this->own);
        $this->actingAs($manager);
        Filament::setCurrentPanel('unit');
    }

    public function test_unit_lain_dari_url_diganti_unit_sendiri(): void
    {
        Livewire::withQueryParams(['unit' => $this->foreign->id])
            ->test(FiguraMutu::class)
            ->assertSet('selectedUnitId', $this->own->id)
            ->assertDontSee('Unit Asing Rahasia')
            ->assertSee('Belum ada indikator aktif untuk unit ini');

        $this->assertNotifiedWith('Unit tidak tersedia', 'Pilih salah satu unit Anda');
    }

    public function test_unit_lain_lewat_payload_dibuang(): void
    {
        Livewire::test(FiguraMutu::class)
            ->set('selectedUnitId', $this->foreign->id)
            ->assertSet('selectedUnitId', null)
            ->assertDontSee('Unit Asing Rahasia')
            ->assertDontSee('Belum ada indikator aktif');

        $this->assertNotifiedWith('Unit tidak tersedia', 'bukan unit Anda');
    }

    public function test_unit_sendiri_tetap_dipakai(): void
    {
        Livewire::withQueryParams(['unit' => $this->own->id])
            ->test(FiguraMutu::class)
            ->assertSet('selectedUnitId', $this->own->id);
    }
}
