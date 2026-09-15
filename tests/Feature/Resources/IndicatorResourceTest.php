<?php

namespace Tests\Feature\Resources;

use App\Filament\Admin\Resources\IndicatorResource\Pages\CreateIndicator;
use App\Filament\Admin\Resources\IndicatorResource\Pages\EditIndicator;
use App\Filament\Admin\Resources\IndicatorResource\Pages\ListIndicators;
use App\Models\Book;
use App\Models\BookIndicator;
use App\Models\Indicator;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class IndicatorResourceTest extends TestCase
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
        $this->actingAs($this->admin);
    }

    public function test_admin_can_create_indicator(): void
    {
        Livewire::test(CreateIndicator::class)
            ->set('data.judul_indikator', 'Kepatuhan Identifikasi Pasien')
            ->set('data.definisi_operasional', 'Pasien diidentifikasi sebelum tindakan')
            ->set('data.layer', 'nasional')
            ->set('data.dimensi_mutu', 'keselamatan')
            ->set('data.jenis_indikator', 'proses')
            ->set('data.satuan_pengukur', 'persentase')
            ->set('data.periode_analisa_dan_pelaporan', 'bulanan')
            ->set('data.penanggung_jawab', $this->admin->name)
            ->set('data.tujuan_peningkatan_mutu', 'Meningkatkan kepatuhan identifikasi pasien')
            ->set('data.dasar_pemikiran', 'Permenkes Keselamatan Pasien')
            ->set('data.numerator', 'Jumlah pasien teridentifikasi')
            ->set('data.denominator', 'Total pasien')
            ->set('data.target_pencapaian', 100)
            ->set('data.target_type', 'maximize')
            ->set('data.kriteria_inklusi', 'Seluruh pasien yang diidentifikasi')
            ->set('data.kriteria_eksklusi', 'Tidak Ada')
            ->set('data.metode_pengumpulan_data', 'retrospektif')
            ->set('data.sumber_data', 'Rekam Medis')
            ->set('data.instrumen_pengambilan_data', 'Lembar Observasi')
            ->set('data.besar_sample', 'Total populasi')
            ->set('data._cara_sampling_tipe', 'total')
            ->set('data.cara_pengambilan_sample', 'Total Populasi')
            ->set('data.periode_pengumpulan_data', 'bulanan')
            ->set('data.penyajian_data', ['tabel', 'run_chart'])
            ->set('data.is_active', true)
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('indicators', ['judul_indikator' => 'Kepatuhan Identifikasi Pasien']);
    }

    public function test_longest_texts_the_form_accepts_fit_their_columns(): void
    {
        // Postgres menolak isian di atas varchar(255) dengan galat umum, tapi sqlite
        // tidak menegakkan panjang varchar sama sekali. Yang bisa dijaga di sini
        // adalah tipe kolomnya.
        foreach (['formula', 'besar_sample', 'cara_pengambilan_sample'] as $column) {
            $this->assertSame('text', Schema::getColumnType('indicators', $column), "Kolom {$column} harus text.");
        }

        $indicator = Indicator::factory()->create([
            'satuan_pengukur' => 'persentase',
            'numerator' => str_repeat('n', 250),
            'denominator' => str_repeat('d', 250),
        ]);

        // 250 + " / " + 250 + " × 100%"
        $this->assertSame(510, mb_strlen($indicator->fresh()->formula));
    }

    public function test_judul_and_definisi_are_required(): void
    {
        Livewire::test(CreateIndicator::class)
            ->set('data.judul_indikator', '')
            ->set('data.definisi_operasional', '')
            ->call('create')
            ->assertHasFormErrors(['judul_indikator', 'definisi_operasional']);
    }

    public function test_layer_is_required(): void
    {
        Livewire::test(CreateIndicator::class)
            ->set('data.judul_indikator', 'Test')
            ->set('data.layer', null)
            ->call('create')
            ->assertHasFormErrors(['layer']);
    }

    #[DataProvider('validTargetProvider')]
    public function test_target_boundary_is_accepted_on_create(float|int $target): void
    {
        Livewire::test(CreateIndicator::class)
            ->set('data.target_pencapaian', $target)
            ->call('create')
            ->assertHasNoFormErrors(['target_pencapaian']);
    }

    #[DataProvider('invalidTargetProvider')]
    public function test_invalid_target_is_rejected_on_create(mixed $target): void
    {
        Livewire::test(CreateIndicator::class)
            ->set('data.target_pencapaian', $target)
            ->call('create')
            ->assertHasFormErrors(['target_pencapaian']);
    }

    #[DataProvider('validTargetProvider')]
    public function test_target_boundary_is_accepted_on_edit(float|int $target): void
    {
        $indicator = Indicator::factory()->create();

        Livewire::test(EditIndicator::class, ['record' => $indicator->getRouteKey()])
            ->set('data.target_pencapaian', $target)
            ->call('save')
            ->assertHasNoFormErrors(['target_pencapaian']);
    }

    #[DataProvider('invalidTargetProvider')]
    public function test_invalid_target_is_rejected_on_edit(mixed $target): void
    {
        $indicator = Indicator::factory()->create();

        Livewire::test(EditIndicator::class, ['record' => $indicator->getRouteKey()])
            ->set('data.target_pencapaian', $target)
            ->call('save')
            ->assertHasFormErrors(['target_pencapaian']);
    }

    public static function validTargetProvider(): array
    {
        return [
            'zero' => [0],
            'one hundred' => [100],
        ];
    }

    public static function invalidTargetProvider(): array
    {
        return [
            'negative' => [-0.01],
            'decimal above maximum' => [100.01],
            'well above maximum' => [150],
            'non numeric' => ['bukan angka'],
        ];
    }

    public function test_admin_can_soft_delete_indicator(): void
    {
        $indicator = Indicator::factory()->create();

        Livewire::test(ListIndicators::class)
            ->callTableAction('delete', $indicator);

        $this->assertSoftDeleted('indicators', ['id' => $indicator->id]);
    }

    public function test_admin_can_restore_indicator(): void
    {
        $indicator = Indicator::factory()->create();
        $indicator->delete();

        Livewire::test(ListIndicators::class)
            ->callTableAction('restore', $indicator);

        $this->assertNotSoftDeleted('indicators', ['id' => $indicator->id]);
    }

    public function test_indicator_list_shows_usage_count(): void
    {
        $indicator = Indicator::factory()->create();
        $book = Book::factory()->active()->create();
        BookIndicator::create([
            'book_id' => $book->id,
            'indicator_id' => $indicator->id,
            'snapshot_data' => $indicator->toArray(),
        ]);

        Livewire::test(ListIndicators::class)
            ->assertCanSeeTableRecords([$indicator]);
    }

    public function test_edit_page_shows_dynamic_title_and_renders(): void
    {
        $indicator = Indicator::factory()->create(['judul_indikator' => 'Kepatuhan Cuci Tangan']);

        Livewire::test(EditIndicator::class, [
            'record' => $indicator->getRouteKey(),
        ])
            ->assertSee('Ubah Indikator: Kepatuhan Cuci Tangan')
            ->assertSet('data.judul_indikator', 'Kepatuhan Cuci Tangan');
    }

    public function test_draft_can_be_saved(): void
    {
        Livewire::test(CreateIndicator::class)
            ->set('data.judul_indikator', 'Draft Indikator')
            ->set('data.layer', 'nasional')
            ->call('saveDraft')
            ->assertNotified();

        $draft = Indicator::whereNotNull('draft_data')->first();
        $this->assertNotNull($draft);
        $this->assertEquals('Draft Indikator', $draft->draft_data['judul_indikator'] ?? null);
    }

    public function test_selecting_inm_layer_autofills_satuan_when_empty(): void
    {
        Livewire::test(CreateIndicator::class)
            ->set('data.satuan_pengukur', null)
            ->set('data.layer', 'nasional')
            ->assertSet('data.satuan_pengukur', 'persentase');
    }

    public function test_inm_layer_does_not_override_existing_satuan(): void
    {
        Livewire::test(CreateIndicator::class)
            ->set('data.satuan_pengukur', 'rasio')
            ->set('data.layer', 'nasional')
            ->assertSet('data.satuan_pengukur', 'rasio');
    }

    public function test_error_callout_visible_after_invalid_submit(): void
    {
        Livewire::test(CreateIndicator::class)
            ->set('data.judul_indikator', '')
            ->set('data.definisi_operasional', '')
            ->call('create')
            ->assertHasFormErrors(['judul_indikator', 'definisi_operasional'])
            ->assertSee('Lengkapi field bertanda merah');
    }

    public function test_recently_saved_row_is_marked_for_highlight(): void
    {
        $indicator = Indicator::factory()->create();
        session()->flash('highlight_indicator_id', $indicator->id);

        Livewire::test(ListIndicators::class)
            ->assertCanSeeTableRecords([$indicator])
            ->assertSeeHtml('indicator-row-highlight');
    }

    public function test_can_create_indicator_with_new_penanggung_jawab_name(): void
    {
        User::factory()->create(['name' => 'Tim Mutu IGD', 'is_active' => true]);

        Livewire::test(CreateIndicator::class)
            ->set('data.judul_indikator', 'Indikator PJ Baru')
            ->set('data.definisi_operasional', 'Definisi')
            ->set('data.layer', 'unit')
            ->set('data.dimensi_mutu', 'keselamatan')
            ->set('data.jenis_indikator', 'proses')
            ->set('data.satuan_pengukur', 'persentase')
            ->set('data.periode_analisa_dan_pelaporan', 'bulanan')
            ->set('data.tujuan_peningkatan_mutu', 'Tujuan Indikator PJ Baru')
            ->set('data.dasar_pemikiran', 'Dasar Pemikiran PJ Baru')
            ->set('data.numerator', 'Numerator Baru')
            ->set('data.denominator', 'Denominator Baru')
            ->set('data.target_pencapaian', 80)
            ->set('data.target_type', 'maximize')
            ->set('data.kriteria_inklusi', 'Semua pasien yang relevan')
            ->set('data.kriteria_eksklusi', 'Tidak Ada')
            ->set('data.metode_pengumpulan_data', 'retrospektif')
            ->set('data.sumber_data', 'Rekam Medis')
            ->set('data.instrumen_pengambilan_data', 'Lembar Observasi')
            ->set('data.besar_sample', 'Total populasi')
            ->set('data._cara_sampling_tipe', 'total')
            ->set('data.cara_pengambilan_sample', 'Total Populasi')
            ->set('data.periode_pengumpulan_data', 'bulanan')
            ->set('data.penyajian_data', ['tabel'])
            ->set('data.penanggung_jawab', 'Tim Mutu IGD')
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('indicators', [
            'judul_indikator' => 'Indikator PJ Baru',
            'penanggung_jawab' => 'Tim Mutu IGD',
        ]);
    }

    public function test_can_create_indicator_with_dynamically_created_penanggung_jawab(): void
    {
        // "PJ Sangat Baru" does NOT exist in User or existing indicators.

        Livewire::test(CreateIndicator::class)
            ->set('data.judul_indikator', 'Indikator PJ Sangat Baru')
            ->set('data.definisi_operasional', 'Definisi')
            ->set('data.layer', 'unit')
            ->set('data.dimensi_mutu', 'keselamatan')
            ->set('data.jenis_indikator', 'proses')
            ->set('data.satuan_pengukur', 'persentase')
            ->set('data.periode_analisa_dan_pelaporan', 'bulanan')
            ->set('data.tujuan_peningkatan_mutu', 'Tujuan Indikator PJ Baru')
            ->set('data.dasar_pemikiran', 'Dasar Pemikiran PJ Baru')
            ->set('data.numerator', 'Numerator Baru')
            ->set('data.denominator', 'Denominator Baru')
            ->set('data.target_pencapaian', 80)
            ->set('data.target_type', 'maximize')
            ->set('data.kriteria_inklusi', 'Semua pasien yang relevan')
            ->set('data.kriteria_eksklusi', 'Tidak Ada')
            ->set('data.metode_pengumpulan_data', 'retrospektif')
            ->set('data.sumber_data', 'Rekam Medis')
            ->set('data.instrumen_pengambilan_data', 'Lembar Observasi')
            ->set('data.besar_sample', 'Total populasi')
            ->set('data._cara_sampling_tipe', 'total')
            ->set('data.cara_pengambilan_sample', 'Total Populasi')
            ->set('data.periode_pengumpulan_data', 'bulanan')
            ->set('data.penyajian_data', ['tabel'])
            ->set('data.penanggung_jawab', 'PJ Sangat Baru')
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('indicators', [
            'judul_indikator' => 'Indikator PJ Sangat Baru',
            'penanggung_jawab' => 'PJ Sangat Baru',
        ]);
    }

    /**
     * Draft disimpan sebagai baris indicators sungguhan. Sebelum diperbaiki,
     * "Simpan Draft" membuat judulnya sendiri bentrok sehingga penyimpanan
     * final ditolak dengan "sudah digunakan" yang menunjuk draft milik
     * pengguna itu sendiri, tanpa jalan keluar dari layar tersebut.
     */
    public function test_saving_a_draft_does_not_block_saving_the_same_indicator(): void
    {
        $judul = 'Persentase Petugas Security yang bersertifikat';

        Livewire::test(CreateIndicator::class)
            ->set('data.judul_indikator', $judul)
            ->set('data.layer', 'unit')
            ->call('saveDraft');

        $this->assertDatabaseHas('indicators', ['judul_indikator' => $judul]);

        Livewire::test(CreateIndicator::class)
            ->set('data.judul_indikator', $judul)
            ->call('create')
            ->assertHasNoFormErrors(['judul_indikator']);
    }

    public function test_two_real_indicators_still_cannot_share_a_title(): void
    {
        Indicator::factory()->create([
            'judul_indikator' => 'Kepatuhan Kebersihan Tangan',
            'draft_data' => null,
        ]);

        Livewire::test(CreateIndicator::class)
            ->set('data.judul_indikator', 'Kepatuhan Kebersihan Tangan')
            ->call('create')
            ->assertHasFormErrors(['judul_indikator']);
    }

    public function test_title_differing_only_in_letter_case_is_rejected(): void
    {
        Indicator::factory()->create([
            'judul_indikator' => 'Kepatuhan Kebersihan Tangan',
            'draft_data' => null,
        ]);

        Livewire::test(CreateIndicator::class)
            ->set('data.judul_indikator', 'Kepatuhan kebersihan tangan ')
            ->call('create')
            ->assertHasFormErrors(['judul_indikator']);
    }

    public function test_editing_an_indicator_may_change_the_case_of_its_own_title(): void
    {
        $indicator = Indicator::factory()->create(['judul_indikator' => 'Kepatuhan kebersihan tangan']);

        Livewire::test(EditIndicator::class, ['record' => $indicator->getRouteKey()])
            ->set('data.judul_indikator', 'Kepatuhan Kebersihan Tangan')
            ->call('save')
            ->assertHasNoFormErrors(['judul_indikator']);
    }

    public function test_collection_method_outside_the_standard_options_is_accepted(): void
    {
        // Kamus profil 2026 memakai "SIMRS Farmasi", "Sertifikasi", dan sejenisnya.
        Livewire::test(CreateIndicator::class)
            ->set('data.metode_pengumpulan_data', 'SIMRS Farmasi')
            ->call('create')
            ->assertHasNoFormErrors(['metode_pengumpulan_data']);
    }

    public function test_daily_and_semester_reporting_periods_are_accepted(): void
    {
        Livewire::test(CreateIndicator::class)
            ->set('data.periode_analisa_dan_pelaporan', ['harian', 'bulanan', 'semesteran', 'tahunan'])
            ->call('create')
            ->assertHasNoErrors([
                'data.periode_analisa_dan_pelaporan.0',
                'data.periode_analisa_dan_pelaporan.1',
                'data.periode_analisa_dan_pelaporan.2',
                'data.periode_analisa_dan_pelaporan.3',
            ]);
    }

    public function test_unfinished_drafts_are_hidden_from_the_indicator_list(): void
    {
        Indicator::factory()->create([
            'judul_indikator' => 'Indikator Selesai',
            'draft_data' => null,
        ]);

        Indicator::factory()->create([
            'judul_indikator' => 'Indikator Setengah Jadi',
            'draft_data' => ['judul_indikator' => 'Indikator Setengah Jadi'],
        ]);

        Livewire::test(ListIndicators::class)
            ->assertCanSeeTableRecords(Indicator::where('judul_indikator', 'Indikator Selesai')->get())
            ->assertCanNotSeeTableRecords(
                Indicator::where('judul_indikator', 'Indikator Setengah Jadi')->get()
            );
    }

    /**
     * Draft dulu ditandai lewat sesi browser, sehingga login ulang membuatnya
     * yatim: barisnya tetap ada tetapi form terbuka kosong dan pengguna
     * melihat pekerjaannya seolah hilang.
     */
    public function test_draft_survives_logging_out_and_back_in(): void
    {
        $judul = 'Keberhasilan Pengolahan Limbah Padat Berbahaya';

        Livewire::test(CreateIndicator::class)
            ->set('data.judul_indikator', $judul)
            ->set('data.sumber_data', 'Logbook Harian')
            ->call('saveDraft');

        auth()->logout();
        session()->flush();
        $this->actingAs($this->admin);

        Livewire::test(CreateIndicator::class)
            ->assertSet('data.judul_indikator', $judul)
            ->assertSet('data.sumber_data', 'Logbook Harian');
    }

    public function test_one_user_draft_is_not_loaded_for_another_user(): void
    {
        Livewire::test(CreateIndicator::class)
            ->set('data.judul_indikator', 'Draft Milik Admin Pertama')
            ->call('saveDraft');

        $lain = User::factory()->create(['is_active' => true]);
        $lain->assignRole('admin');
        $this->actingAs($lain);

        Livewire::test(CreateIndicator::class)
            ->assertSet('data.judul_indikator', null);
    }

    public function test_draft_can_be_discarded_to_start_a_new_indicator(): void
    {
        Livewire::test(CreateIndicator::class)
            ->set('data.judul_indikator', 'Draft Yang Akan Dibuang')
            ->call('saveDraft');

        Livewire::test(CreateIndicator::class)
            ->assertSet('data.judul_indikator', 'Draft Yang Akan Dibuang')
            ->call('discardDraft')
            ->assertSet('data.judul_indikator', null);

        $this->assertDatabaseMissing('indicators', [
            'judul_indikator' => 'Draft Yang Akan Dibuang',
        ]);
    }

    public function test_draft_is_removed_once_the_indicator_is_finally_saved(): void
    {
        $judul = 'Persentase Petugas Security Bersertifikat';

        Livewire::test(CreateIndicator::class)
            ->set('data.judul_indikator', $judul)
            ->call('saveDraft');

        Livewire::test(CreateIndicator::class)
            ->set('data.judul_indikator', $judul)
            ->set('data.definisi_operasional', 'Definisi')
            ->set('data.layer', 'unit')
            ->set('data.dimensi_mutu', 'efektif')
            ->set('data.jenis_indikator', 'proses')
            ->set('data.satuan_pengukur', 'persentase')
            ->set('data.periode_analisa_dan_pelaporan', 'bulanan')
            ->set('data.numerator', 'Jumlah A')
            ->set('data.denominator', 'Jumlah B')
            ->set('data.target_pencapaian', 80)
            ->set('data.target_type', 'maximize')
            ->set('data.dasar_pemikiran', 'Dasar')
            ->set('data.tujuan_peningkatan_mutu', 'Tujuan')
            ->set('data.kriteria_inklusi', 'Semua')
            ->set('data.kriteria_eksklusi', 'Tidak Ada')
            ->set('data.metode_pengumpulan_data', 'retrospektif')
            ->set('data.sumber_data', 'Rekam Medis')
            ->set('data.instrumen_pengambilan_data', 'Lembar Observasi')
            ->set('data.besar_sample', 'Total populasi')
            ->set('data.cara_pengambilan_sample', 'Total Populasi')
            ->set('data.periode_pengumpulan_data', 'bulanan')
            ->set('data.penyajian_data', ['tabel'])
            ->set('data.penanggung_jawab', 'Kepala Unit')
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertSame(0, Indicator::whereNotNull('draft_data')->count());
        $this->assertSame(1, Indicator::where('judul_indikator', $judul)->count());
    }
}
