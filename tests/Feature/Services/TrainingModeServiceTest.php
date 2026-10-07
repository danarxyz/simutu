<?php

namespace Tests\Feature\Services;

use App\Enums\SettingKey;
use App\Events\DailyInputChanged;
use App\Models\Book;
use App\Models\BookIndicator;
use App\Models\DailyInput;
use App\Models\Indicator;
use App\Models\IndicatorUnitMapping;
use App\Models\Setting;
use App\Models\Unit;
use App\Models\User;
use App\Services\TrainingModeService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\SettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class TrainingModeServiceTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    private TrainingModeService $service;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->seed(SettingsSeeder::class);
        $this->service = app(TrainingModeService::class);
    }

    private function makeMapping(Unit $unit): IndicatorUnitMapping
    {
        $book = Book::factory()->active()->create(['year' => now()->year]);
        $indicator = Indicator::factory()->create();

        $bookIndicator = BookIndicator::create([
            'book_id' => $book->id,
            'indicator_id' => $indicator->id,
            'snapshot_data' => $indicator->toArray(),
        ]);

        return IndicatorUnitMapping::create([
            'book_indicator_id' => $bookIndicator->id,
            'unit_id' => $unit->id,
            'is_active' => true,
        ]);
    }

    private function makeInput(IndicatorUnitMapping $mapping, string $createdAt): DailyInput
    {
        $input = DailyInput::withoutGlobalScopes()->create([
            'mapping_id' => $mapping->id,
            'input_date' => now()->toDateString(),
            'numerator_value' => 5,
            'denominator_value' => 10,
            'entered_by' => User::factory()->create()->id,
        ]);

        // created_at ditulis langsung: timestamp relatif terhadap jam mulai sesi
        // adalah satu-satunya pembatas jangkauan pembersihan, jadi harus bisa diuji.
        DailyInput::withoutGlobalScopes()->where('id', $input->id)->update(['created_at' => $createdAt]);

        return $input->refresh();
    }

    public function test_mode_tidak_aktif_sebelum_dinyalakan(): void
    {
        $this->assertFalse($this->service->isActive());
        $this->assertNull($this->service->startedAt());
        $this->assertSame([], $this->service->unitIds());
    }

    public function test_start_menyalakan_banner_dan_mencatat_unit_peserta(): void
    {
        $unit = Unit::factory()->create();

        $this->service->start([$unit->id]);

        $this->assertTrue($this->service->isActive());
        $this->assertSame([$unit->id], $this->service->unitIds());
        $this->assertTrue(Setting::get(SettingKey::SystemBannerActive));
        $this->assertSame('warning', Setting::get(SettingKey::SystemBannerType));
    }

    public function test_start_menolak_tanpa_unit(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->service->start([]);
    }

    public function test_stop_memulihkan_banner_ke_nilai_sebelum_latihan(): void
    {
        Setting::firstWhere('key', 'system_banner_message')->update(['value' => 'Pengumuman lama']);
        Setting::firstWhere('key', 'system_banner_active')->update(['value' => '0']);
        Cache::flush();

        $unit = Unit::factory()->create();
        $this->service->start([$unit->id]);
        $this->service->stop(purge: false);

        $this->assertFalse($this->service->isActive());
        $this->assertFalse(Setting::get(SettingKey::SystemBannerActive));
        $this->assertSame('Pengumuman lama', Setting::get(SettingKey::SystemBannerMessage));
    }

    /**
     * Pembersihan harus membangkitkan DailyInputChanged, karena itulah satu-satunya
     * jalur pembatalan cache capaian (DailyInputObserver -> DailyInputChanged ->
     * InvalidateLaporanCacheListener).
     *
     * Builder::delete() yang dipakai pada awalnya adalah mass delete: Eloquent
     * tidak membangkitkan event model, jadi cache Redis tetap menyimpan angka
     * latihan. Database terlihat bersih sementara laporan dan monitoring masih
     * menampilkan hasil latihan sampai TTL 15 menit habis.
     *
     * Diuji pada tingkat event, bukan dengan membaca ulang capaian: di lingkungan
     * uji CACHE_STORE=array membuat store default dan store('redis') menjadi dua
     * instance array terpisah, sehingga pembacaan ulang selalu tampak gagal
     * walaupun jalurnya benar. Di produksi keduanya store yang sama.
     */
    public function test_purge_membangkitkan_event_pembatalan_cache(): void
    {
        $peserta = Unit::factory()->create();
        $this->service->start([$peserta->id]);
        $this->makeInput($this->makeMapping($peserta), now()->addMinute()->toDateTimeString());

        Event::fake([DailyInputChanged::class]);

        $this->service->stop(purge: true);

        Event::assertDispatched(DailyInputChanged::class);
    }

    /**
     * Invarian utama fitur ini. Unit yang tidak ikut latihan tidak boleh
     * kehilangan data apa pun, termasuk data yang dibuat pada rentang waktu
     * sesi: itu data sungguhan dari unit yang tidak membaca pengumuman.
     */
    public function test_purge_hanya_menghapus_data_unit_peserta(): void
    {
        $peserta = Unit::factory()->create();
        $bukanPeserta = Unit::factory()->create();

        $this->service->start([$peserta->id]);

        $inputPeserta = $this->makeInput($this->makeMapping($peserta), now()->addMinute()->toDateTimeString());
        $inputLain = $this->makeInput($this->makeMapping($bukanPeserta), now()->addMinute()->toDateTimeString());

        $this->service->stop(purge: true);

        $this->assertDatabaseMissing('daily_inputs', ['id' => $inputPeserta->id]);
        $this->assertDatabaseHas('daily_inputs', ['id' => $inputLain->id]);
    }

    /**
     * Data peserta dari SEBELUM sesi adalah data produksi mereka sendiri.
     * Pembersihan dibatasi jam mulai, bukan seluruh riwayat unit.
     */
    public function test_purge_tidak_menghapus_data_sebelum_sesi_mulai(): void
    {
        $peserta = Unit::factory()->create();
        $mapping = $this->makeMapping($peserta);
        $lama = $this->makeInput($mapping, now()->subDays(3)->toDateTimeString());

        $this->service->start([$peserta->id]);
        $this->service->stop(purge: true);

        $this->assertDatabaseHas('daily_inputs', ['id' => $lama->id]);
    }

    public function test_stop_tanpa_purge_membiarkan_data_latihan(): void
    {
        $peserta = Unit::factory()->create();
        $this->service->start([$peserta->id]);
        $input = $this->makeInput($this->makeMapping($peserta), now()->addMinute()->toDateTimeString());

        $this->service->stop(purge: false);

        $this->assertDatabaseHas('daily_inputs', ['id' => $input->id]);
    }

    public function test_preview_melaporkan_jumlah_dan_unit_di_luar_peserta(): void
    {
        $peserta = Unit::factory()->create();
        $bukanPeserta = Unit::factory()->create(['name' => 'Unit Produksi']);

        $this->service->start([$peserta->id]);

        $this->makeInput($this->makeMapping($peserta), now()->addMinute()->toDateTimeString());
        $this->makeInput($this->makeMapping($bukanPeserta), now()->addMinute()->toDateTimeString());

        $preview = $this->service->preview();

        $this->assertSame(1, $preview['total']);
        $this->assertSame([['unit' => 'Unit Produksi', 'jumlah' => 1]], $preview['outsiders']);
    }

    /**
     * Jam mulai yang tak terbaca harus diperlakukan sebagai mode tidak aktif.
     * Kalau dianggap "sejak awal waktu", pembersihan menyapu seluruh riwayat.
     */
    public function test_jam_mulai_rusak_tidak_membuat_purge_menyapu_semua(): void
    {
        $peserta = Unit::factory()->create();
        $this->service->start([$peserta->id]);
        $lama = $this->makeInput($this->makeMapping($peserta), now()->subYear()->toDateTimeString());

        Setting::firstWhere('key', 'training_mode_started_at')->update(['value' => 'bukan-tanggal']);
        Cache::flush();

        $this->assertNull($this->service->startedAt());
        $this->assertSame(0, $this->service->preview()['total']);

        $this->service->stop(purge: true);

        $this->assertDatabaseHas('daily_inputs', ['id' => $lama->id]);
    }

    /**
     * Daftar unit yang hilang berarti pembersihan tidak punya batas jangkauan.
     * Harus menolak jalan, bukan menebak.
     */
    public function test_tanpa_daftar_unit_purge_tidak_menghapus_apa_pun(): void
    {
        $unit = Unit::factory()->create();
        $this->service->start([$unit->id]);
        $input = $this->makeInput($this->makeMapping($unit), now()->addMinute()->toDateTimeString());

        Setting::firstWhere('key', 'training_mode_unit_ids')->update(['value' => '']);
        Cache::flush();

        $this->service->stop(purge: true);

        $this->assertDatabaseHas('daily_inputs', ['id' => $input->id]);
    }

    /**
     * Nilai pemulihan yang rusak tidak boleh meninggalkan banner latihan
     * menyala di produksi. Harus jatuh ke keadaan aman.
     */
    public function test_nilai_pemulihan_rusak_tetap_mematikan_banner(): void
    {
        $unit = Unit::factory()->create();
        $this->service->start([$unit->id]);

        Setting::firstWhere('key', 'training_mode_restore')->update(['value' => '{rusak']);
        Cache::flush();

        $this->service->stop(purge: false);

        $this->assertFalse(Setting::get(SettingKey::SystemBannerActive));
    }

    /**
     * Nama arsip sesi sebelumnya tidak boleh tersisa: admin akan menganggap
     * arsip lama sebagai titik pulih sesi yang baru.
     */
    public function test_start_mengosongkan_nama_arsip_sesi_sebelumnya(): void
    {
        Setting::firstWhere('key', 'training_mode_backup_file')->update(['value' => 'pre-latihan-lama.zip']);
        Cache::flush();

        $unit = Unit::factory()->create();
        $this->service->start([$unit->id]);

        $this->assertNull($this->service->backupFile());
    }

    public function test_stop_mengosongkan_nama_arsip(): void
    {
        $unit = Unit::factory()->create();
        $this->service->start([$unit->id]);

        Setting::firstWhere('key', 'training_mode_backup_file')->update(['value' => 'pre-latihan-x.zip']);
        Cache::flush();
        $this->assertSame('pre-latihan-x.zip', $this->service->backupFile());

        $this->service->stop(purge: false);

        $this->assertNull($this->service->backupFile());
    }
}
