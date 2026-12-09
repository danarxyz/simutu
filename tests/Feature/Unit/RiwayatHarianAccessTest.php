<?php

namespace Tests\Feature\Unit;

use App\Filament\Unit\Pages\RiwayatHarian;
use App\Models\Book;
use App\Models\BookIndicator;
use App\Models\DailyInput;
use App\Models\Indicator;
use App\Models\IndicatorUnitMapping;
use App\Models\IndicatorValidation;
use App\Models\SubmissionPeriod;
use App\Models\Unit;
use App\Models\User;
use App\Services\WaNotificationService;
use Carbon\Carbon;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\AssertsNotifiedMessage;
use Tests\TestCase;

/**
 * Hak akses Rekapan Harian: data hanya untuk anggota unit, keputusan validasi hanya
 * untuk penanggung jawab unit itu. Semua dicek di server, bukan dari state browser.
 */
class RiwayatHarianAccessTest extends TestCase
{
    use AssertsNotifiedMessage;
    use RefreshDatabase;

    private Book $book;

    private Unit $unit;

    private User $pj;

    private User $pengisi;

    private IndicatorUnitMapping $mapping;

    private SubmissionPeriod $period;

    private MockInterface $wa;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-09 10:00:00');
        Queue::fake();
        Http::preventStrayRequests();
        $this->wa = $this->spy(WaNotificationService::class);
        Filament::setCurrentPanel(Filament::getPanel('unit'));

        $this->book = Book::factory()->active()->create(['year' => 2026]);
        $this->unit = Unit::factory()->create();
        $this->pj = $this->makeUser('penanggungjawab_unit', $this->unit);
        $this->pengisi = $this->makeUser('pengisi_data_unit', $this->unit);
        [$this->mapping, $this->period] = $this->makeSubmission($this->unit, 'Indikator Unit Sendiri');
    }

    private function makeUser(string $role, Unit ...$units): User
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole($role);

        foreach ($units as $unit) {
            $user->units()->attach($unit);
        }

        return $user;
    }

    /** @return array{0: IndicatorUnitMapping, 1: SubmissionPeriod} */
    private function makeSubmission(Unit $unit, string $title): array
    {
        $indicator = Indicator::factory()->create(['judul_indikator' => $title]);
        $bookIndicator = BookIndicator::create([
            'book_id' => $this->book->id,
            'indicator_id' => $indicator->id,
            'snapshot_data' => $indicator->toArray(),
        ]);
        $mapping = IndicatorUnitMapping::create(['book_indicator_id' => $bookIndicator->id, 'unit_id' => $unit->id]);
        DB::table('indicator_unit_mappings')->where('id', $mapping->id)->update(['created_at' => '2026-10-01 00:00:00']);
        DailyInput::factory()->create([
            'mapping_id' => $mapping->id,
            'input_date' => '2026-11-05',
            'numerator_value' => 7,
            'denominator_value' => 13,
        ]);
        $period = SubmissionPeriod::updateOrCreate(
            ['book_id' => $this->book->id, 'unit_id' => $unit->id, 'period_year' => 2026, 'period_month' => 11],
            ['validation_status' => 'pending', 'submitted_at' => now()],
        );

        return [$mapping, $period];
    }

    private function openPage(User $user, ?Unit $unit = null): Testable
    {
        return Livewire::actingAs($user)->test(RiwayatHarian::class, [
            'urlUnitId' => ($unit ?? $this->unit)->id,
            'urlMonth' => '2026-11',
        ]);
    }

    private function addValidation(string $status, ?string $note = null): void
    {
        IndicatorValidation::create([
            'submission_period_id' => $this->period->id,
            'mapping_id' => $this->mapping->id,
            'status' => $status,
            'note' => $note,
            'validated_by' => $this->pj->id,
            'validated_at' => now(),
        ]);
    }

    private function assertPeriodUntouched(): void
    {
        $this->assertSame(0, IndicatorValidation::where('submission_period_id', $this->period->id)->count());
        $this->assertSame('pending', $this->period->fresh()->validation_status);
        $this->wa->shouldNotHaveReceived('dispatchForUnit');
    }

    // ─── Properti yang tidak boleh diubah browser ────────────────────────────

    /** @return array<string, array{0: string, 1: mixed}> */
    public static function lockedProperties(): array
    {
        return [
            'unitOptions' => ['unitOptions', [['id' => 999, 'label' => 'x']]],
            'isPj' => ['isPj', true],
            'activePeriodId' => ['activePeriodId', 999],
            'periodValidationStatus' => ['periodValidationStatus', 'pending'],
            'reviewSummary' => ['reviewSummary', ['all_reviewed' => true, 'pending' => 1]],
        ];
    }

    #[DataProvider('lockedProperties')]
    public function test_browser_tidak_bisa_mengubah_properti_hak_akses(string $property, mixed $value): void
    {
        $page = $this->openPage($this->pengisi);

        $this->expectException(CannotUpdateLockedPropertyException::class);

        $page->set($property, $value);
    }

    // ─── Baca data ───────────────────────────────────────────────────────────

    /** @return array<string, array{0: string}> */
    public static function unitRoles(): array
    {
        return ['pengisi' => ['pengisi_data_unit'], 'pj' => ['penanggungjawab_unit']];
    }

    #[DataProvider('unitRoles')]
    public function test_data_unit_lain_tidak_terbaca_dengan_mengganti_pilihan_unit(string $role): void
    {
        $own = Unit::factory()->create();
        $other = Unit::factory()->create();
        $this->makeSubmission($other, 'RAHASIA UNIT LAIN');
        $user = $this->makeUser($role, $own);

        $this->openPage($user, $own)
            ->set('selectedUnitId', $other->id)
            ->call('prevMonth')
            ->call('nextMonth')
            ->assertSet('tableData', [])
            ->assertSet('activePeriodId', null)
            ->assertDontSee('RAHASIA UNIT LAIN');
    }

    #[DataProvider('unitRoles')]
    public function test_data_unit_tidak_terbaca_setelah_penugasan_dicabut(string $role): void
    {
        $unit = Unit::factory()->create();
        $this->makeSubmission($unit, 'DATA UNIT YANG DICABUT');
        $user = $this->makeUser($role, $unit);
        $page = $this->openPage($user, $unit);
        $this->assertNotEmpty($page->get('tableData'));

        // unitOptions di browser masih memuat unit ini.
        $user->units()->detach($unit);

        $page->call('prevMonth')->call('nextMonth')
            ->assertSet('tableData', [])
            ->assertSet('activePeriodId', null);
    }

    public function test_pengisi_tetap_bisa_membaca_matriks_unitnya(): void
    {
        $page = $this->openPage($this->pengisi);

        $this->assertSame('Indikator Unit Sendiri', $page->get('tableData')[0]['judul']);
        $this->assertSame(7, (int) $page->get('tableData')[0]['total_n']);
        $page->assertSet('isPj', false)->assertSet('activePeriodId', null);
    }

    public function test_catatan_validasi_tidak_terbaca_setelah_bukan_pj_lagi(): void
    {
        $this->addValidation('rejected', 'CATATAN INTERNAL PJ');
        $page = $this->openPage($this->pj);

        $this->pj->syncRoles(['pengisi_data_unit']);
        $page->call('mountAction', 'validateIndicator', ['mapping_id' => $this->mapping->id]);

        $this->assertSame('', data_get($page->get('mountedActions'), '0.data.note', ''));
    }

    public function test_catatan_validasi_tidak_terbaca_setelah_dikeluarkan_dari_unit(): void
    {
        $this->addValidation('rejected', 'CATATAN INTERNAL PJ');
        $page = $this->openPage($this->pj);

        $this->pj->units()->detach($this->unit);
        $page->call('mountAction', 'validateIndicator', ['mapping_id' => $this->mapping->id]);

        $this->assertSame('', data_get($page->get('mountedActions'), '0.data.note', ''));
    }

    // ─── Keputusan validasi ──────────────────────────────────────────────────

    public function test_pengisi_tidak_bisa_menyetujui_menolak_atau_finalisasi(): void
    {
        $this->openPage($this->pengisi)
            ->assertActionHidden('approveAllRemaining')
            ->assertActionHidden('finalizePeriod')
            ->call('submitRejectIndicator', $this->mapping->id, 'coba tolak')
            ->call('mountAction', 'approveAllRemaining')
            ->call('callMountedAction')
            ->call('mountAction', 'finalizePeriod')
            ->call('callMountedAction')
            ->call('mountAction', 'validateIndicator', ['mapping_id' => $this->mapping->id])
            ->call('callMountedAction');

        $this->assertNotifiedWith('Validasi tidak dilakukan', 'penanggung jawab unit ini');
        $this->assertPeriodUntouched();
    }

    /** @return array<string, array{0: string}> */
    public static function lostAccess(): array
    {
        return ['role PJ dicabut' => ['role'], 'dikeluarkan dari unit' => ['unit']];
    }

    private function revoke(string $how): void
    {
        $how === 'role'
            ? $this->pj->syncRoles(['pengisi_data_unit'])
            : $this->pj->units()->detach($this->unit);
    }

    #[DataProvider('lostAccess')]
    public function test_tab_lama_tidak_bisa_menyetujui_satu_indikator(string $how): void
    {
        $page = $this->openPage($this->pj)
            ->call('mountAction', 'validateIndicator', ['mapping_id' => $this->mapping->id]);

        $this->revoke($how);
        $page->call('callMountedAction');

        $this->assertPeriodUntouched();
    }

    #[DataProvider('lostAccess')]
    public function test_tab_lama_tidak_bisa_menolak_indikator(string $how): void
    {
        $page = $this->openPage($this->pj);

        $this->revoke($how);
        $page->call('submitRejectIndicator', $this->mapping->id, 'catatan');

        $this->assertNotifiedWith('Validasi tidak dilakukan', 'Muat ulang halaman');
        $this->assertPeriodUntouched();
    }

    #[DataProvider('lostAccess')]
    public function test_tab_lama_tidak_bisa_setujui_semua(string $how): void
    {
        $page = $this->openPage($this->pj)->assertActionVisible('approveAllRemaining');

        $this->revoke($how);
        $page->call('mountAction', 'approveAllRemaining')->call('callMountedAction');

        $this->assertPeriodUntouched();
    }

    #[DataProvider('lostAccess')]
    public function test_tab_lama_tidak_bisa_finalisasi(string $how): void
    {
        $this->addValidation('approved');
        $page = $this->openPage($this->pj)
            ->assertActionVisible('finalizePeriod')
            ->call('mountAction', 'finalizePeriod');

        $this->revoke($how);
        $page->call('callMountedAction');

        $this->assertSame('pending', $this->period->fresh()->validation_status);
        $this->wa->shouldNotHaveReceived('dispatchForUnit');
    }

    // ─── Alur sah ────────────────────────────────────────────────────────────

    public function test_pj_tetap_bisa_review_dan_finalisasi(): void
    {
        $page = $this->openPage($this->pj)
            ->assertSet('isPj', true)
            ->assertSet('activePeriodId', $this->period->id)
            ->callAction('approveAllRemaining')
            ->assertActionVisible('finalizePeriod')
            ->callAction('finalizePeriod')
            ->assertHasNoActionErrors();

        $page->assertSet('periodValidationStatus', 'approved');
        $this->assertSame('approved', $this->period->fresh()->validation_status);
        $this->assertSame($this->pj->id, (int) $this->period->fresh()->validated_by);
        $this->wa->shouldHaveReceived('dispatchForUnit')->once();
    }

    public function test_pj_dua_unit_bisa_pindah_unit_lalu_memvalidasi(): void
    {
        $second = Unit::factory()->create();
        [$secondMapping, $secondPeriod] = $this->makeSubmission($second, 'Indikator Unit Kedua');
        $this->pj->units()->attach($second);

        $this->openPage($this->pj)
            ->set('selectedUnitId', $second->id)
            ->assertSet('activePeriodId', $secondPeriod->id)
            ->call('submitRejectIndicator', $secondMapping->id, 'Perbaiki numerator.');

        $this->assertDatabaseHas('indicator_validations', [
            'submission_period_id' => $secondPeriod->id,
            'mapping_id' => $secondMapping->id,
            'status' => 'rejected',
            'validated_by' => $this->pj->id,
        ]);
    }
}
