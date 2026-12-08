<?php

namespace Tests\Feature\Filament\Unit;

use App\Enums\WaEventType;
use App\Filament\Unit\Pages\InputHarian;
use App\Models\Book;
use App\Models\BookIndicator;
use App\Models\DailyInput;
use App\Models\Indicator;
use App\Models\IndicatorUnitMapping;
use App\Models\SubmissionPeriod;
use App\Models\Unit;
use App\Models\User;
use App\Models\WaNotificationRule;
use App\Models\WaSendLog;
use App\Models\WaTemplate;
use App\Services\Wa\WaCircuitBreaker;
use Carbon\Carbon;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class InputHarianTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel(Filament::getPanel('unit'));
    }

    private function createMappingWithYear(int $unitId, int $year, array $attrs = []): IndicatorUnitMapping
    {
        $book = Book::factory()->create(['year' => $year]);
        $indicator = Indicator::factory()->create();
        $bookIndicator = BookIndicator::create([
            'book_id' => $book->id,
            'indicator_id' => $indicator->id,
            'snapshot_data' => $indicator->toArray(),
        ]);

        return IndicatorUnitMapping::factory()->create(array_merge([
            'unit_id' => $unitId,
            'book_indicator_id' => $bookIndicator->id,
        ], $attrs));
    }

    public function test_pengisi_cannot_edit_approved_period(): void
    {
        $unit = Unit::factory()->create();
        $pengisi = User::factory()->create();
        $pengisi->assignRole('pengisi_data_unit');
        $pengisi->units()->attach($unit);

        $book = Book::factory()->create(['year' => now()->year]);
        $period = SubmissionPeriod::factory()->create([
            'unit_id' => $unit->id,
            'book_id' => $book->id,
            'period_month' => now()->subMonth()->month,
            'period_year' => now()->subMonth()->year,
            'is_open' => true,
            'validation_status' => 'approved',
        ]);

        $mapping = $this->createMappingWithYear($unit->id, now()->year);

        $this->actingAs($pengisi);

        // selectMapping should show a toast and NOT set selectedMappingId
        Livewire::test(InputHarian::class)
            ->call('selectMapping', $mapping->id)
            ->assertNotified()
            ->assertSet('selectedMappingId', null);
    }

    public function test_deeplink_unit_id_selects_the_correct_unit_for_multi_unit_user(): void
    {
        $unitA = Unit::factory()->create(['name' => 'Unit A Alfabetis']);
        $unitB = Unit::factory()->create(['name' => 'Unit B Kedua']);

        $pengisi = User::factory()->create();
        $pengisi->assignRole('pengisi_data_unit');
        $pengisi->units()->attach([$unitA->id, $unitB->id]);

        $this->actingAs($pengisi);

        Livewire::test(InputHarian::class, ['urlUnitId' => $unitB->id])
            ->assertSet('selectedUnitId', $unitB->id);
    }

    public function test_deeplink_unit_id_belonging_to_another_user_falls_back_to_default_unit(): void
    {
        $unitA = Unit::factory()->create(['name' => 'Unit A Alfabetis']);
        $unitB = Unit::factory()->create(['name' => 'Unit B Kedua']);
        $foreignUnit = Unit::factory()->create(['name' => 'Unit Bukan Milik']);

        $pengisi = User::factory()->create();
        $pengisi->assignRole('pengisi_data_unit');
        $pengisi->units()->attach([$unitA->id, $unitB->id]);

        $this->actingAs($pengisi);

        Livewire::test(InputHarian::class, ['urlUnitId' => $foreignUnit->id])
            ->assertSet('selectedUnitId', $unitA->id);
    }

    public function test_submit_button_is_disabled_when_required_input_is_missing_and_empty_input_is_validated_on_submit(): void
    {
        $unit = Unit::factory()->create();
        $pengisi = User::factory()->create();
        $pengisi->assignRole('pengisi_data_unit');
        $pengisi->units()->attach($unit);

        [$year, $month] = [now()->subMonth()->year, now()->subMonth()->month];

        SubmissionPeriod::factory()->create([
            'unit_id' => $unit->id,
            'period_month' => $month,
            'period_year' => $year,
            'is_open' => true,
            'validation_status' => 'pending',
        ]);

        $periodStart = Carbon::create($year, $month, 1);
        $mapping = $this->createMappingWithYear($unit->id, $year, [
            'created_at' => $periodStart->copy()->subDay(),
        ]);

        $this->actingAs($pengisi);

        $monthParam = $year.'-'.str_pad((string) $month, 2, '0', STR_PAD_LEFT);
        $dateParam = $monthParam.'-15';
        $component = Livewire::withQueryParams(['month' => $monthParam])
            ->test(InputHarian::class)
            ->call('selectDate', $dateParam)
            ->call('selectMapping', $mapping->id);

        $html = $component->html();
        preg_match('/<button[^>]*x-on:click="\$wire\.requestConfirm\('.$mapping->id.',[^>]*>/s', $html, $matches);

        $this->assertNotEmpty($matches, 'Submit button not found in rendered output.');
        $this->assertMatchesRegularExpression('/(^|\s)disabled(\s|>)/', $matches[0]);

        $component
            ->call('requestConfirm', $mapping->id)
            ->assertSet("inputs.{$mapping->id}.error", 'Isi pembilang dan penyebut terlebih dahulu.')
            ->assertSet('showConfirmModal', false);
    }

    public function test_submit_confirms_on_single_click_using_live_dom_values_even_if_not_yet_synced(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 7, 1, 9));

        $unit = Unit::factory()->create();
        $pengisi = User::factory()->create();
        $pengisi->assignRole('pengisi_data_unit');
        $pengisi->units()->attach($unit);

        $book = Book::factory()->create(['year' => 2026, 'status' => 'active']);
        $indicator = Indicator::factory()->create([
            'target_pencapaian' => 80,
            'target_type' => 'maximize',
        ]);
        $bookIndicator = BookIndicator::create([
            'book_id' => $book->id,
            'indicator_id' => $indicator->id,
            'snapshot_data' => $indicator->toArray(),
        ]);
        $mapping = IndicatorUnitMapping::factory()->create([
            'unit_id' => $unit->id,
            'book_indicator_id' => $bookIndicator->id,
            'created_at' => Carbon::create(2026, 6, 30),
        ]);

        $this->actingAs($pengisi);

        // Simulates a click fired before the debounced wire:model sync landed:
        // $this->inputs[$mapping->id]['n'/'d'] is still empty server-side, but
        // the live DOM values are passed straight through to requestConfirm().
        Livewire::withQueryParams(['month' => '2026-07'])
            ->test(InputHarian::class)
            ->call('selectDate', '2026-07-01')
            ->call('selectMapping', $mapping->id)
            ->assertSet("inputs.{$mapping->id}.n", null)
            ->call('requestConfirm', $mapping->id, '7', '10')
            ->assertSet("inputs.{$mapping->id}.error", '')
            ->assertSet('showConfirmModal', true)
            ->assertSet("inputs.{$mapping->id}.n", '7')
            ->assertSet("inputs.{$mapping->id}.d", '10');
    }

    public function test_period_progress_reflects_snapshot_mapping_count(): void
    {
        $unit = Unit::factory()->create();
        $pengisi = User::factory()->create();
        $pengisi->assignRole('pengisi_data_unit');
        $pengisi->units()->attach($unit);

        [$year, $month] = [now()->subMonth()->year, now()->subMonth()->month];
        $periodStart = Carbon::create($year, $month, 1);

        // One snapshot mapping (before period start), one added mid-month (not counted)
        $snapshotMapping = $this->createMappingWithYear($unit->id, $year, [
            'created_at' => $periodStart->copy()->subDay(),
        ]);
        $this->createMappingWithYear($unit->id, $year, [
            'created_at' => $periodStart->copy()->addDays(10),
        ]);

        $daysInMonth = $periodStart->daysInMonth;
        foreach (range(1, $daysInMonth) as $day) {
            DailyInput::factory()->create([
                'mapping_id' => $snapshotMapping->id,
                'input_date' => Carbon::create($year, $month, $day),
                'numerator_value' => 1,
                'denominator_value' => 2,
            ]);
        }

        $this->actingAs($pengisi);

        $monthParam = $year.'-'.str_pad((string) $month, 2, '0', STR_PAD_LEFT);
        $component = Livewire::withQueryParams(['month' => $monthParam])
            ->test(InputHarian::class);

        $progress = $component->get('periodProgress');
        $this->assertTrue($progress['is_complete']);
        $this->assertSame($daysInMonth, $progress['filled_days']);
    }

    public function test_deadline_hint_shows_on_current_and_grace_target_month(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 7, 1, 9));

        $unit = Unit::factory()->create();
        $pengisi = User::factory()->create();
        $pengisi->assignRole('pengisi_data_unit');
        $pengisi->units()->attach($unit);

        $this->createMappingWithYear($unit->id, 2026, [
            'created_at' => Carbon::create(2026, 5, 31),
        ]);

        $this->actingAs($pengisi);

        Livewire::withQueryParams(['month' => '2026-07'])
            ->test(InputHarian::class)
            ->assertSet('deadlineHints.0.context', 'reminder')
            ->assertSet('deadlineHints.0.targetMonth', '2026-06');

        Livewire::withQueryParams(['month' => '2026-06'])
            ->test(InputHarian::class)
            ->assertSet('deadlineHints.0.context', 'target')
            ->assertSet('deadlineHints.0.targetMonth', '2026-06');

        Livewire::withQueryParams(['month' => '2026-05'])
            ->test(InputHarian::class)
            ->assertSet('deadlineHints', []);
    }

    public function test_primary_input_action_and_calendar_render_before_completion_reminders(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 7, 4, 9));

        $unit = Unit::factory()->create();
        $pengisi = User::factory()->create();
        $pengisi->assignRole('pengisi_data_unit');
        $pengisi->units()->attach($unit);

        $book = Book::factory()->create(['year' => 2026, 'status' => 'active']);
        $indicator = Indicator::factory()->create();
        $bookIndicator = BookIndicator::create([
            'book_id' => $book->id,
            'indicator_id' => $indicator->id,
            'snapshot_data' => $indicator->toArray(),
        ]);
        $mapping = IndicatorUnitMapping::factory()->create([
            'unit_id' => $unit->id,
            'book_indicator_id' => $bookIndicator->id,
            'created_at' => Carbon::create(2026, 5, 31),
        ]);

        // Mapping ke buku aktif otomatis membuat SubmissionPeriod Juli 2026
        // (SubmissionPeriodService via IndicatorUnitMappingObserver), jadi tidak
        // perlu dibuat manual lagi di sini.

        DailyInput::factory()->create([
            'mapping_id' => $mapping->id,
            'input_date' => Carbon::create(2026, 7, 4),
            'numerator_value' => 1,
            'denominator_value' => 2,
        ]);

        $this->actingAs($pengisi);

        $html = Livewire::withQueryParams(['month' => '2026-07'])
            ->test(InputHarian::class)
            ->html();

        $ctaPosition = strpos($html, 'Catat data mutu hari ini');
        $calendarPosition = strpos($html, '<span class="font-semibold text-gray-800 capitalize">Juli 2026</span>');
        $yesterdayReminderPosition = strpos($html, '3 Juli</span> kemarin masih kosong');
        $graceReminderPosition = strpos($html, 'Juni 2026:</span>');

        $this->assertNotFalse($ctaPosition, 'Primary CTA was not rendered.');
        $this->assertNotFalse($calendarPosition, 'Calendar heading was not rendered.');
        $this->assertNotFalse($yesterdayReminderPosition, 'Yesterday reminder was not rendered.');
        $this->assertNotFalse($graceReminderPosition, 'Grace reminder was not rendered.');
        $this->assertLessThan($calendarPosition, $ctaPosition, 'Primary CTA must render before the calendar.');
        $this->assertLessThan($yesterdayReminderPosition, $calendarPosition, 'Calendar must render before the yesterday reminder.');
        $this->assertLessThan($graceReminderPosition, $calendarPosition, 'Calendar must render before the grace reminder.');
    }

    public function test_deadline_button_navigates_to_target_month(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 7, 1, 9));

        $unit = Unit::factory()->create();
        $pengisi = User::factory()->create();
        $pengisi->assignRole('pengisi_data_unit');
        $pengisi->units()->attach($unit);

        $this->createMappingWithYear($unit->id, 2026, [
            'created_at' => Carbon::create(2026, 5, 31),
        ]);

        $this->actingAs($pengisi);

        Livewire::withQueryParams(['month' => '2026-07'])
            ->test(InputHarian::class)
            ->call('goToDeadlineMonth', '2026-06')
            ->assertSet('currentMonth', '2026-06')
            ->assertSet('deadlineHints.0.context', 'target')
            ->assertSet('deadlineHints.0.targetMonth', '2026-06');
    }

    public function test_operator_can_save_daily_input_from_input_harian_page(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 7, 1, 9));

        $unit = Unit::factory()->create();
        $pengisi = User::factory()->create();
        $pengisi->assignRole('pengisi_data_unit');
        $pengisi->units()->attach($unit);

        $book = Book::factory()->create(['year' => 2026, 'status' => 'active']);
        $indicator = Indicator::factory()->create([
            'target_pencapaian' => 80,
            'target_type' => 'maximize',
        ]);
        $bookIndicator = BookIndicator::create([
            'book_id' => $book->id,
            'indicator_id' => $indicator->id,
            'snapshot_data' => $indicator->toArray(),
        ]);
        $mapping = IndicatorUnitMapping::factory()->create([
            'unit_id' => $unit->id,
            'book_indicator_id' => $bookIndicator->id,
            'created_at' => Carbon::create(2026, 6, 30),
        ]);

        // Mapping ke buku aktif otomatis membuat SubmissionPeriod Juli 2026
        // (SubmissionPeriodService via IndicatorUnitMappingObserver), jadi tidak
        // perlu dibuat manual lagi di sini.

        $this->actingAs($pengisi);

        Livewire::withQueryParams(['month' => '2026-07'])
            ->test(InputHarian::class)
            ->call('selectDate', '2026-07-01')
            ->call('selectMapping', $mapping->id)
            ->set("inputs.{$mapping->id}.n", '7')
            ->set("inputs.{$mapping->id}.d", '10')
            ->call('requestConfirm', $mapping->id)
            ->assertSet('showConfirmModal', true)
            ->call('saveOne')
            ->assertSet('showConfirmModal', false);

        $this->assertDatabaseHas('daily_inputs', [
            'mapping_id' => $mapping->id,
            'input_date' => '2026-07-01 00:00:00',
            'numerator_value' => 7,
            'denominator_value' => 10,
            'entered_by' => $pengisi->id,
        ]);
    }

    public function test_sesi_lama_tidak_boleh_menimpa_perubahan_sesi_lain(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 7, 1, 9));

        $unit = Unit::factory()->create();
        $pengisi = User::factory()->create();
        $pengisi->assignRole('pengisi_data_unit');
        $pengisi->units()->attach($unit);

        $book = Book::factory()->create(['year' => 2026, 'status' => 'active']);
        $indicator = Indicator::factory()->create();
        $bookIndicator = BookIndicator::create([
            'book_id' => $book->id,
            'indicator_id' => $indicator->id,
            'snapshot_data' => $indicator->toArray(),
        ]);
        $mapping = IndicatorUnitMapping::factory()->create([
            'unit_id' => $unit->id,
            'book_indicator_id' => $bookIndicator->id,
            'created_at' => Carbon::create(2026, 6, 30),
        ]);
        DailyInput::factory()->create([
            'mapping_id' => $mapping->id,
            'input_date' => '2026-07-01',
            'numerator_value' => 1,
            'denominator_value' => 10,
            'entered_by' => $pengisi->id,
        ]);

        $this->actingAs($pengisi);

        $firstSession = Livewire::withQueryParams(['month' => '2026-07'])
            ->test(InputHarian::class)
            ->call('selectDate', '2026-07-01');
        $staleSession = Livewire::withQueryParams(['month' => '2026-07'])
            ->test(InputHarian::class)
            ->call('selectDate', '2026-07-01');

        Carbon::setTestNow(Carbon::create(2026, 7, 1, 9, 0, 1));
        $firstSession
            ->set("inputs.{$mapping->id}.n", '5')
            ->set("inputs.{$mapping->id}.d", '10')
            ->call('requestConfirm', $mapping->id)
            ->call('saveOne');

        Carbon::setTestNow(Carbon::create(2026, 7, 1, 9, 0, 2));
        $staleSession
            ->set("inputs.{$mapping->id}.n", '9')
            ->set("inputs.{$mapping->id}.d", '10')
            ->call('requestConfirm', $mapping->id)
            ->call('saveOne')
            ->assertNotified('Data sudah berubah');

        $this->assertDatabaseHas('daily_inputs', [
            'mapping_id' => $mapping->id,
            'input_date' => '2026-07-01 00:00:00',
            'numerator_value' => 5,
            'denominator_value' => 10,
        ]);

        Carbon::setTestNow();
    }

    public function test_operator_can_save_and_continue_to_next_indicator(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 7, 1, 9));

        $unit = Unit::factory()->create();
        $pengisi = User::factory()->create();
        $pengisi->assignRole('pengisi_data_unit');
        $pengisi->units()->attach($unit);

        $book = Book::factory()->create(['year' => 2026, 'status' => 'active']);
        $firstIndicator = Indicator::factory()->create(['judul_indikator' => 'Indikator Pertama']);
        $secondIndicator = Indicator::factory()->create(['judul_indikator' => 'Indikator Kedua']);

        $firstBookIndicator = BookIndicator::create([
            'book_id' => $book->id,
            'indicator_id' => $firstIndicator->id,
            'snapshot_data' => $firstIndicator->toArray(),
        ]);
        $secondBookIndicator = BookIndicator::create([
            'book_id' => $book->id,
            'indicator_id' => $secondIndicator->id,
            'snapshot_data' => $secondIndicator->toArray(),
        ]);

        $firstMapping = IndicatorUnitMapping::factory()->create([
            'unit_id' => $unit->id,
            'book_indicator_id' => $firstBookIndicator->id,
            'created_at' => Carbon::create(2026, 6, 30),
        ]);
        $secondMapping = IndicatorUnitMapping::factory()->create([
            'unit_id' => $unit->id,
            'book_indicator_id' => $secondBookIndicator->id,
            'created_at' => Carbon::create(2026, 6, 30),
        ]);

        // Mapping ke buku aktif otomatis membuat SubmissionPeriod Juli 2026
        // (SubmissionPeriodService via IndicatorUnitMappingObserver), jadi tidak
        // perlu dibuat manual lagi di sini.

        $this->actingAs($pengisi);

        Livewire::withQueryParams(['month' => '2026-07'])
            ->test(InputHarian::class)
            ->call('selectDate', '2026-07-01')
            ->call('selectMapping', $firstMapping->id)
            ->set("inputs.{$firstMapping->id}.n", '7')
            ->set("inputs.{$firstMapping->id}.d", '10')
            ->call('requestConfirm', $firstMapping->id)
            ->call('saveOne', true)
            ->assertSet('selectedMappingId', $secondMapping->id)
            ->assertSet('isDirty', false);

        $this->assertDatabaseHas('daily_inputs', [
            'mapping_id' => $firstMapping->id,
            'input_date' => '2026-07-01 00:00:00',
            'numerator_value' => 7,
            'denominator_value' => 10,
            'entered_by' => $pengisi->id,
        ]);
    }

    public function test_unsaved_input_is_discarded_when_returning_to_indicator_list(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 7, 1, 9));

        $unit = Unit::factory()->create();
        $pengisi = User::factory()->create();
        $pengisi->assignRole('pengisi_data_unit');
        $pengisi->units()->attach($unit);

        $book = Book::factory()->create(['year' => 2026, 'status' => 'active']);
        $indicator = Indicator::factory()->create();
        $bookIndicator = BookIndicator::create([
            'book_id' => $book->id,
            'indicator_id' => $indicator->id,
            'snapshot_data' => $indicator->toArray(),
        ]);
        $mapping = IndicatorUnitMapping::factory()->create([
            'unit_id' => $unit->id,
            'book_indicator_id' => $bookIndicator->id,
            'created_at' => Carbon::create(2026, 6, 30),
        ]);

        // Mapping ke buku aktif otomatis membuat SubmissionPeriod Juli 2026
        // (SubmissionPeriodService via IndicatorUnitMappingObserver), jadi tidak
        // perlu dibuat manual lagi di sini.

        $this->actingAs($pengisi);

        Livewire::withQueryParams(['month' => '2026-07'])
            ->test(InputHarian::class)
            ->call('selectDate', '2026-07-01')
            ->call('selectMapping', $mapping->id)
            ->set("inputs.{$mapping->id}.n", '7')
            ->set("inputs.{$mapping->id}.d", '10')
            ->call('backToIndicatorList')
            ->assertSet("inputs.{$mapping->id}.n", '')
            ->assertSet("inputs.{$mapping->id}.d", '')
            ->assertSet('selectedMappingId', null);

        $this->assertDatabaseMissing('daily_inputs', [
            'mapping_id' => $mapping->id,
            'input_date' => '2026-07-01 00:00:00',
        ]);
    }

    public function test_pending_validation_shows_truthful_wa_status_inline(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 7, 6, 9));

        $unit = Unit::factory()->create();
        $pengisi = User::factory()->create();
        $pengisi->assignRole('pengisi_data_unit');
        $pengisi->units()->attach($unit);

        $book = Book::factory()->create(['year' => 2026, 'status' => 'active']);
        SubmissionPeriod::factory()->create([
            'unit_id' => $unit->id,
            'book_id' => $book->id,
            'period_month' => 6,
            'period_year' => 2026,
            'is_open' => true,
            'validation_status' => 'pending',
        ]);

        $this->createMappingWithYear($unit->id, 2026, [
            'created_at' => Carbon::create(2026, 5, 31),
        ]);

        WaSendLog::factory()->create([
            'unit_id' => $unit->id,
            'trigger_label' => WaEventType::ValidationRequested->value,
            'period_key' => 'juni-2026:'.$unit->id,
            'status' => 'queued',
            'error_message' => null,
        ]);

        $this->actingAs($pengisi);

        Livewire::withQueryParams(['month' => '2026-06'])
            ->test(InputHarian::class)
            ->assertSee('Sistem sedang memproses notifikasi WhatsApp')
            ->assertSee('Notifikasi manager')
            ->assertSee('Di antrian')
            ->assertSee('Provider sudah menerima pesan, menunggu konfirmasi akhir.')
            ->assertDontSee('Notifikasi WhatsApp sudah dikirim');
    }

    public function test_pending_validation_without_wa_log_shows_not_recorded_status(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 7, 6, 9));

        $unit = Unit::factory()->create();
        $pengisi = User::factory()->create();
        $pengisi->assignRole('pengisi_data_unit');
        $pengisi->units()->attach($unit);

        $book = Book::factory()->create(['year' => 2026, 'status' => 'active']);
        SubmissionPeriod::factory()->create([
            'unit_id' => $unit->id,
            'book_id' => $book->id,
            'period_month' => 6,
            'period_year' => 2026,
            'is_open' => true,
            'validation_status' => 'pending',
        ]);

        $this->createMappingWithYear($unit->id, 2026, [
            'created_at' => Carbon::create(2026, 5, 31),
        ]);

        $this->actingAs($pengisi);

        Livewire::withQueryParams(['month' => '2026-06'])
            ->test(InputHarian::class)
            ->assertSee('Belum tercatat')
            ->assertSee('Belum ada log pengiriman untuk pengajuan ini.')
            ->assertDontSee('Notifikasi WhatsApp sudah dikirim');
    }

    public function test_submit_validation_immediately_shows_held_wa_status_when_circuit_open(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 7, 1, 9));
        config(['services.kaiwa.api_key' => 'test-key', 'services.kaiwa.device_id' => '01HZDEVICE0000000000000000']);
        Http::fake();
        app(WaCircuitBreaker::class)->open('poll:device_connection_failed');

        $pic = User::factory()->create(['phone_number' => '081234567890']);
        $unit = Unit::factory()->create(['pic_user_id' => $pic->id]);
        $pengisi = User::factory()->create();
        $pengisi->assignRole('pengisi_data_unit');
        $pengisi->units()->attach($unit);

        $template = WaTemplate::factory()->forEvent(WaEventType::ValidationRequested)->create();
        WaNotificationRule::factory()->create([
            'wa_template_id' => $template->id,
            'recipients' => ['type' => 'pic'],
        ]);

        $book = Book::factory()->create(['year' => 2026, 'status' => 'active']);
        $indicator = Indicator::factory()->create();
        $bookIndicator = BookIndicator::create([
            'book_id' => $book->id,
            'indicator_id' => $indicator->id,
            'snapshot_data' => $indicator->toArray(),
        ]);
        $mapping = IndicatorUnitMapping::factory()->create([
            'unit_id' => $unit->id,
            'book_indicator_id' => $bookIndicator->id,
            'created_at' => Carbon::create(2026, 5, 31),
        ]);

        foreach (range(1, 30) as $day) {
            DailyInput::factory()->create([
                'mapping_id' => $mapping->id,
                'input_date' => Carbon::create(2026, 6, $day),
                'numerator_value' => 1,
                'denominator_value' => 2,
            ]);
        }

        SubmissionPeriod::factory()->create([
            'unit_id' => $unit->id,
            'book_id' => $book->id,
            'period_month' => 6,
            'period_year' => 2026,
            'is_open' => true,
            'validation_status' => null,
        ]);

        $this->actingAs($pengisi);

        Livewire::withQueryParams(['month' => '2026-06'])
            ->test(InputHarian::class)
            ->call('submitValidation')
            ->assertNotified()
            ->assertSee('Tertahan');

        $this->assertDatabaseHas('wa_send_logs', [
            'unit_id' => $unit->id,
            'trigger_label' => WaEventType::ValidationRequested->value,
            'status' => 'held',
        ]);
    }

    public function test_unit_without_indicators_shows_honest_message_without_dead_end_button(): void
    {
        $unit = Unit::factory()->create();
        $pengisi = User::factory()->create();
        $pengisi->assignRole('pengisi_data_unit');
        $pengisi->units()->attach($unit);

        $this->actingAs($pengisi);

        Livewire::test(InputHarian::class)
            ->assertSet('unitHasIndicators', false)
            ->assertSee('Unit ini belum memiliki indikator')
            ->assertDontSee('Ajukan Buka Periode')
            ->assertDontSee('TERKUNCI');
    }

    public function test_genuinely_locked_period_still_shows_lock_message_and_reopen_button(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 7, 6, 9));

        $unit = Unit::factory()->create();
        $pengisi = User::factory()->create();
        $pengisi->assignRole('pengisi_data_unit');
        $pengisi->units()->attach($unit);

        $book = Book::factory()->create(['year' => 2026, 'status' => 'active']);
        $indicator = Indicator::factory()->create();
        $bookIndicator = BookIndicator::create([
            'book_id' => $book->id,
            'indicator_id' => $indicator->id,
            'snapshot_data' => $indicator->toArray(),
        ]);
        IndicatorUnitMapping::factory()->create([
            'unit_id' => $unit->id,
            'book_indicator_id' => $bookIndicator->id,
            'created_at' => Carbon::create(2026, 5, 31),
        ]);

        // Mapping ke buku aktif otomatis membuat periode Juli 2026 (open);
        // di sini kita simulasikan periode itu sudah dikunci grace-period.
        SubmissionPeriod::query()
            ->where('unit_id', $unit->id)
            ->where('period_month', 7)
            ->where('period_year', 2026)
            ->update(['is_open' => false, 'locked_at' => Carbon::create(2026, 7, 6, 0, 5)]);

        $this->actingAs($pengisi);

        Livewire::withQueryParams(['month' => '2026-07'])
            ->test(InputHarian::class)
            ->assertSet('unitHasIndicators', true)
            ->assertSee('terkunci')
            ->assertSee('Ajukan Buka Periode');
    }

    public function test_indicator_mapped_mid_month_can_be_listed_and_saved_for_that_month(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 7, 20, 9));

        $unit = Unit::factory()->create();
        $pengisi = User::factory()->create();
        $pengisi->assignRole('pengisi_data_unit');
        $pengisi->units()->attach($unit);

        // Mapped on the 15th, well after the month started
        $mapping = $this->createMappingWithYear($unit->id, 2026, [
            'created_at' => Carbon::create(2026, 7, 15, 10),
        ]);

        SubmissionPeriod::factory()->create([
            'unit_id' => $unit->id,
            'period_month' => 7,
            'period_year' => 2026,
            'is_open' => true,
            'validation_status' => 'pending',
        ]);

        $this->actingAs($pengisi);

        Livewire::withQueryParams(['month' => '2026-07'])
            ->test(InputHarian::class)
            ->call('selectDate', '2026-07-16')
            ->assertSet("inputs.{$mapping->id}.n", '')
            ->call('selectMapping', $mapping->id)
            ->assertSet('selectedMappingId', $mapping->id)
            ->set("inputs.{$mapping->id}.n", '7')
            ->set("inputs.{$mapping->id}.d", '10')
            ->call('requestConfirm', $mapping->id, '7', '10')
            ->assertSet("inputs.{$mapping->id}.error", '')
            ->assertSet('showConfirmModal', true)
            ->call('saveOne');

        $this->assertDatabaseHas('daily_inputs', [
            'mapping_id' => $mapping->id,
            'input_date' => '2026-07-16 00:00:00',
            'numerator_value' => 7,
            'denominator_value' => 10,
        ]);

        Carbon::setTestNow();
    }
}
