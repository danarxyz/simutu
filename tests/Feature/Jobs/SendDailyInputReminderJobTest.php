<?php

namespace Tests\Feature\Jobs;

use App\Jobs\SendDailyInputReminderJob;
use App\Models\Book;
use App\Models\BookIndicator;
use App\Models\DailyInput;
use App\Models\Indicator;
use App\Models\IndicatorUnitMapping;
use App\Models\SubmissionPeriod;
use App\Models\Unit;
use App\Models\User;
use App\Services\WebPushService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class SendDailyInputReminderJobTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        config()->set('services.webpush.public_key', 'test-public');
        config()->set('services.webpush.private_key', 'test-private');
    }

    /** @return array{0: IndicatorUnitMapping, 1: Unit, 2: User} */
    private function makeHarianMapping(string $periode = 'harian'): array
    {
        $book = Book::factory()->active()->create(['year' => now()->year]);
        $indicator = Indicator::factory()->create(['periode_pengumpulan_data' => $periode]);
        $unit = Unit::factory()->create(['is_active' => true]);

        $user = User::factory()->create();
        $user->assignRole('pengisi_data_unit');
        $user->units()->attach($unit->id);

        $bookIndicator = BookIndicator::create([
            'book_id' => $book->id,
            'indicator_id' => $indicator->id,
            'snapshot_data' => $indicator->toArray(),
        ]);

        $mapping = IndicatorUnitMapping::create([
            'book_indicator_id' => $bookIndicator->id,
            'unit_id' => $unit->id,
            'is_active' => true,
        ]);

        SubmissionPeriod::updateOrCreate([
            'book_id' => $book->id,
            'unit_id' => $unit->id,
            'period_month' => now()->month,
            'period_year' => now()->year,
        ], ['is_open' => true]);

        return [$mapping, $unit, $user];
    }

    /** Merekam panggilan sendToUsers tanpa menyentuh jaringan. */
    private function spyPush(): WebPushService
    {
        $spy = new class extends WebPushService
        {
            /** @var array<int, array{users: array<int, int>, payload: array<string, mixed>}> */
            public array $calls = [];

            public function isConfigured(): bool
            {
                return true;
            }

            public function sendToUsers(array $userIds, array $payload, int $ttl = 14400): int
            {
                $this->calls[] = ['users' => $userIds, 'payload' => $payload];

                return count($userIds);
            }

            public function send(Collection $subscriptions, array $payload, int $ttl = 14400): int
            {
                return 0;
            }
        };

        $this->app->instance(WebPushService::class, $spy);

        return $spy;
    }

    public function test_mengirim_pengingat_saat_input_belum_ada(): void
    {
        [, , $user] = $this->makeHarianMapping();
        $push = $this->spyPush();

        (new SendDailyInputReminderJob)->handle($push);

        $this->assertCount(1, $push->calls);
        $this->assertSame([$user->id], $push->calls[0]['users']);
        $this->assertSame('Input harian belum lengkap', $push->calls[0]['payload']['title']);
        $this->assertSame('/unit/input-harian', $push->calls[0]['payload']['url']);
    }

    public function test_tidak_mengirim_saat_input_sudah_ada(): void
    {
        [$mapping, , $user] = $this->makeHarianMapping();

        DailyInput::create([
            'mapping_id' => $mapping->id,
            'entered_by' => $user->id,
            'input_date' => today(),
            'numerator_value' => 5,
            'denominator_value' => 10,
        ]);

        $push = $this->spyPush();

        (new SendDailyInputReminderJob)->handle($push);

        $this->assertSame([], $push->calls);
    }

    /** N=0 D=0 berarti "tidak ada pasien", bukan belum mengisi (ADR-011). */
    public function test_input_nol_nol_menghentikan_pengingat(): void
    {
        [$mapping, , $user] = $this->makeHarianMapping();

        DailyInput::create([
            'mapping_id' => $mapping->id,
            'entered_by' => $user->id,
            'input_date' => today(),
            'numerator_value' => 0,
            'denominator_value' => 0,
        ]);

        $push = $this->spyPush();

        (new SendDailyInputReminderJob)->handle($push);

        $this->assertSame([], $push->calls);
    }

    /**
     * periode_pengumpulan_data menyatakan periode analisa, bukan ritme pengisian.
     * Hampir semua indikator tercatat 'bulanan' tetapi Input Harian tetap memintanya
     * setiap hari, jadi pengingat harus mengikuti layar itu, bukan kolom tersebut.
     */
    public function test_indikator_bulanan_tetap_ditagih_seperti_layar_input_harian(): void
    {
        $this->makeHarianMapping('bulanan');
        $push = $this->spyPush();

        (new SendDailyInputReminderJob)->handle($push);

        $this->assertCount(1, $push->calls);
    }

    public function test_buku_tidak_aktif_tidak_memicu_pengingat(): void
    {
        [$mapping] = $this->makeHarianMapping();

        $mapping->bookIndicator->book->update(['status' => 'draft']);

        $push = $this->spyPush();

        (new SendDailyInputReminderJob)->handle($push);

        $this->assertSame([], $push->calls);
    }

    public function test_mapping_nonaktif_tidak_memicu_pengingat(): void
    {
        [$mapping] = $this->makeHarianMapping();

        $mapping->update(['is_active' => false]);

        $push = $this->spyPush();

        (new SendDailyInputReminderJob)->handle($push);

        $this->assertSame([], $push->calls);
    }

    public function test_periode_terkunci_tidak_memicu_pengingat(): void
    {
        [, $unit] = $this->makeHarianMapping();

        SubmissionPeriod::withoutGlobalScopes()
            ->where('unit_id', $unit->id)
            ->update(['is_open' => false]);

        $push = $this->spyPush();

        (new SendDailyInputReminderJob)->handle($push);

        $this->assertSame([], $push->calls);
    }

    public function test_putaran_kedua_memakai_tag_sama_agar_menimpa(): void
    {
        [, $unit] = $this->makeHarianMapping();

        $first = $this->spyPush();
        (new SendDailyInputReminderJob('pertama'))->handle($first);

        $second = $this->spyPush();
        (new SendDailyInputReminderJob('kedua'))->handle($second);

        $this->assertSame($first->calls[0]['payload']['tag'], $second->calls[0]['payload']['tag']);
        $this->assertSame('Terakhir untuk hari ini', $second->calls[0]['payload']['title']);
        $this->assertStringContainsString($unit->name, $second->calls[0]['payload']['body']);
    }

    public function test_tidak_mengirim_dua_kali_dalam_putaran_yang_sama(): void
    {
        $this->makeHarianMapping();
        $push = $this->spyPush();

        (new SendDailyInputReminderJob('pertama'))->handle($push);
        (new SendDailyInputReminderJob('pertama'))->handle($push);

        $this->assertCount(1, $push->calls);
    }
}
