<?php

namespace Tests\Feature\Unit;

use App\Enums\RecordStatus;
use App\Filament\Unit\Pages\LaporanUnit;
use App\Filament\Unit\Resources\AtlRecordResource\Pages\ListAtlRecords;
use App\Filament\Unit\Resources\PdsaRecordResource\Pages\EditPdsaRecord;
use App\Models\AtlRecord;
use App\Models\Book;
use App\Models\BookIndicator;
use App\Models\Indicator;
use App\Models\IndicatorUnitMapping;
use App\Models\PdsaRecord;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionMethod;
use Tests\Support\AssertsNotifiedMessage;
use Tests\TestCase;

/**
 * Penulisan ATL dan PDSA oleh unit: indikator dari browser harus milik unit
 * pengguna, dan dokumen yang sudah dikirim atau diverifikasi tidak bisa
 * ditimpa dari tab yang sudah lama terbuka.
 */
class AtlPdsaWriteGuardTest extends TestCase
{
    use AssertsNotifiedMessage;
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    private Unit $unit;

    private Unit $otherUnit;

    private IndicatorUnitMapping $mapping;

    private IndicatorUnitMapping $foreignMapping;

    private User $pj;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        Http::preventStrayRequests();

        $this->unit = Unit::factory()->create();
        $this->otherUnit = Unit::factory()->create();
        $book = Book::factory()->active()->create(['year' => 2026]);
        $this->mapping = $this->mapping($book, $this->unit);
        $this->foreignMapping = $this->mapping($book, $this->otherUnit);

        $this->pj = User::factory()->create(['is_active' => true]);
        $this->pj->assignRole('penanggungjawab_unit');
        $this->pj->units()->attach($this->unit);

        $this->actingAs($this->pj);
        Filament::setCurrentPanel('unit');
    }

    private function mapping(Book $book, Unit $unit): IndicatorUnitMapping
    {
        $indicator = Indicator::factory()->create(['layer' => 'unit']);
        $bookIndicator = BookIndicator::create([
            'book_id' => $book->id,
            'indicator_id' => $indicator->id,
            'snapshot_data' => $indicator->toArray(),
        ]);

        return IndicatorUnitMapping::create([
            'book_indicator_id' => $bookIndicator->id,
            'unit_id' => $unit->id,
        ]);
    }

    private function atlRows(IndicatorUnitMapping $mapping): int
    {
        return AtlRecord::withoutGlobalScopes()->where('mapping_id', $mapping->id)->count();
    }

    private function fillAtl(array $arguments, array $submitted): void
    {
        $page = Livewire::test(LaporanUnit::class)->mountAction('fillAtl', $arguments);
        foreach ($submitted as $field => $value) {
            $page->set("mountedActions.0.data.{$field}", $value);
        }
        $page->callMountedAction();
    }

    private function atlPayload(IndicatorUnitMapping $mapping, int $month = 8, int $year = 2026): array
    {
        return [
            'mapping_id' => $mapping->id,
            'period_month' => $month,
            'period_year' => $year,
            'root_cause' => 'Tenaga kurang.',
            'action_plan' => 'Tambah jadwal.',
        ];
    }

    // ─── fillAtl: mapping_id datang dari field tersembunyi ───────────────────

    public function test_fill_atl_untuk_indikator_sendiri_tersimpan(): void
    {
        $payload = $this->atlPayload($this->mapping);

        $this->fillAtl($payload, $payload);

        $record = AtlRecord::withoutGlobalScopes()->where('mapping_id', $this->mapping->id)->sole();
        $this->assertSame(RecordStatus::Submitted, $record->status);
        $this->assertSame($this->pj->id, $record->submitted_by);
    }

    public function test_fill_atl_dengan_indikator_unit_lain_tidak_menulis(): void
    {
        // Argumen aksi milik unit sendiri, tetapi isian form diganti di browser.
        $this->fillAtl($this->atlPayload($this->mapping), $this->atlPayload($this->foreignMapping));

        $this->assertNotifiedWith('Analisa tidak disimpan: indikator bukan milik unit Anda', 'Muat ulang halaman');
        $this->assertSame(0, $this->atlRows($this->foreignMapping));
        $this->assertSame(0, $this->atlRows($this->mapping));
    }

    public function test_fill_atl_tidak_menimpa_atl_unit_lain(): void
    {
        $foreign = AtlRecord::create([
            'mapping_id' => $this->foreignMapping->id,
            'period_month' => 8,
            'period_year' => 2026,
            'root_cause' => 'Asli.',
            'action_plan' => 'Asli.',
            'status' => RecordStatus::Returned,
        ]);

        $this->fillAtl($this->atlPayload($this->mapping), $this->atlPayload($this->foreignMapping));

        $foreign->refresh();
        $this->assertSame('Asli.', $foreign->root_cause);
        $this->assertSame(RecordStatus::Returned, $foreign->status);
    }

    /** @return array<string, array{0: int, 1: int}> */
    public static function periodeTidakSah(): array
    {
        return [
            'bulan 0' => [0, 2026],
            'bulan 13' => [13, 2026],
            'tahun terlalu kecil' => [8, 1999],
            'tahun terlalu besar' => [8, 2101],
        ];
    }

    #[DataProvider('periodeTidakSah')]
    public function test_fill_atl_dengan_periode_tidak_sah_tidak_menulis(int $month, int $year): void
    {
        $this->fillAtl($this->atlPayload($this->mapping), $this->atlPayload($this->mapping, $month, $year));

        $this->assertNotifiedWith('Analisa tidak disimpan: periode tidak valid', 'buka kembali analisa dari tabel');
        $this->assertSame(0, $this->atlRows($this->mapping));
    }

    public function test_fill_atl_tidak_menimpa_atl_yang_sudah_diverifikasi(): void
    {
        $record = AtlRecord::create([
            'mapping_id' => $this->mapping->id,
            'period_month' => 8,
            'period_year' => 2026,
            'root_cause' => 'Final.',
            'action_plan' => 'Final.',
            'status' => RecordStatus::Reviewed,
        ]);

        $this->fillAtl($this->atlPayload($this->mapping), $this->atlPayload($this->mapping));

        $this->assertNotifiedWith('Analisa tidak diubah', 'sudah ditinjau admin');
        $record->refresh();
        $this->assertSame('Final.', $record->root_cause);
        $this->assertSame(RecordStatus::Reviewed, $record->status);
    }

    // ─── Status ATL memakai tahun yang sedang tampil ─────────────────────────

    public function test_status_atl_memakai_tahun_yang_ditampilkan_bukan_isian_form_terbaru(): void
    {
        foreach ([2026 => RecordStatus::Submitted, 2025 => RecordStatus::Reviewed] as $year => $status) {
            AtlRecord::create([
                'mapping_id' => $this->mapping->id,
                'period_month' => 8,
                'period_year' => $year,
                'root_cause' => 'x',
                'action_plan' => 'y',
                'status' => $status,
            ]);
        }

        $page = Livewire::test(LaporanUnit::class)
            ->set('data.unit_id', $this->unit->id)
            ->set('data.tampilan_periode', 'tahunan')
            ->set('data.tahun', 2026)
            ->call('submit');

        // Form diubah ke 2025 tanpa menekan Tampilkan.
        $page->set('data.tahun', 2025);

        $method = new ReflectionMethod(LaporanUnit::class, 'atlStatuses');
        $statuses = $method->invoke($page->instance());

        $this->assertSame(RecordStatus::Submitted, $statuses[$this->mapping->id][8] ?? null);
    }

    // ─── PDSA: tab lama tidak boleh mengirim ulang dokumen yang sudah final ───

    private function pdsa(RecordStatus $status = RecordStatus::Pending): PdsaRecord
    {
        return PdsaRecord::create([
            'mapping_id' => $this->mapping->id,
            'trigger_quarter' => 2,
            'trigger_year_start' => 2026,
            'plan' => 'Rencana awal.',
            'do_description' => 'Pelaksanaan awal.',
            'study' => 'Evaluasi awal.',
            'action_taken' => 'Tindakan awal.',
            'status' => $status,
        ]);
    }

    public function test_kirim_pdsa_pada_dokumen_pending_tetap_berjalan(): void
    {
        $record = $this->pdsa();

        Livewire::test(EditPdsaRecord::class, ['record' => $record->getRouteKey()])
            ->callAction('submit_pdsa');

        $this->assertSame(RecordStatus::Submitted, $record->fresh()->status);
    }

    public function test_kirim_pdsa_dari_tab_lama_tidak_menimpa_dokumen_terverifikasi(): void
    {
        $record = $this->pdsa();
        $page = Livewire::test(EditPdsaRecord::class, ['record' => $record->getRouteKey()]);

        $record->update(['status' => RecordStatus::Reviewed, 'admin_note' => 'Sudah final.']);

        $page->call('mountAction', 'submit_pdsa')->call('callMountedAction');

        $record->refresh();
        $this->assertSame(RecordStatus::Reviewed, $record->status);
        $this->assertNull($record->submitted_at);
    }

    public function test_kirim_pdsa_dari_tab_lama_ditolak_setelah_role_diturunkan(): void
    {
        $record = $this->pdsa();
        $page = Livewire::test(EditPdsaRecord::class, ['record' => $record->getRouteKey()]);

        $this->pj->syncRoles(['pengisi_data_unit']);

        $page->call('mountAction', 'submit_pdsa')->call('callMountedAction');

        $this->assertSame(RecordStatus::Pending, $record->fresh()->status);
    }

    public function test_simpan_draft_dari_tab_lama_tidak_menimpa_dokumen_terverifikasi(): void
    {
        $record = $this->pdsa();
        $page = Livewire::test(EditPdsaRecord::class, ['record' => $record->getRouteKey()]);

        $record->update(['status' => RecordStatus::Reviewed]);

        $page->set('data.plan', 'Ditimpa dari tab lama.')->call('save');

        $this->assertSame('Rencana awal.', $record->fresh()->plan);
    }

    // ─── ATL lewat tabel: aksi isi/perbaiki ──────────────────────────────────

    public function test_aksi_isi_atl_dari_tab_lama_tidak_menimpa_atl_terverifikasi(): void
    {
        $record = AtlRecord::create([
            'mapping_id' => $this->mapping->id,
            'period_month' => 8,
            'period_year' => 2026,
            'status' => RecordStatus::Pending,
        ]);

        $page = Livewire::test(ListAtlRecords::class);
        $record->update(['status' => RecordStatus::Reviewed, 'root_cause' => 'Final.', 'action_plan' => 'Final.']);

        try {
            $page->callTableAction('edit', $record, ['root_cause' => 'Ditimpa.', 'action_plan' => 'Ditimpa.']);
        } catch (\Throwable) {
            // Aksi tersembunyi boleh menolak dengan pengecualian; yang dinilai adalah datanya.
        }

        $record->refresh();
        $this->assertSame('Final.', $record->root_cause);
        $this->assertSame(RecordStatus::Reviewed, $record->status);
    }
}
