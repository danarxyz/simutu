<?php

namespace Tests\Feature\Admin;

use App\Enums\SettingKey;
use App\Filament\Admin\Pages\SystemSettings;
use App\Jobs\BackupBeforeTrainingModeJob;
use App\Models\Setting;
use App\Models\Unit;
use App\Models\User;
use App\Services\TrainingModeService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\SettingsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\TestCase;

class SystemSettingsTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        // Seed settings records so Setting::get() finds real rows
        (new SettingsSeeder)->run();

        $this->admin = User::factory()->create(['is_active' => true]);
        $this->admin->assignRole('admin');

        Filament::setCurrentPanel('admin');
    }

    public function test_render_tanpa_crash(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(SystemSettings::class)->assertSuccessful();
    }

    public function test_mount_load_grace_period_dari_settings(): void
    {
        $this->actingAs($this->admin);

        // Set grace_period_days to a known value
        Setting::firstWhere('key', 'grace_period_days')?->update(['value' => '7']);
        // Flush cache so Setting::get() reads fresh value
        cache()->forget('setting.grace_period_days');

        $component = Livewire::test(SystemSettings::class);

        $this->assertEquals('7', $component->get('grace_period_days'));
    }

    public function test_save_persist_grace_period_ke_database(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(SystemSettings::class)
            ->set('grace_period_days', '10')
            ->call('save');

        $this->assertEquals('10', Setting::firstWhere('key', 'grace_period_days')?->value);
    }

    public function test_save_persist_banner_active_ke_database(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(SystemSettings::class)
            ->set('banner_active', true)
            ->set('banner_message', 'Sistem dalam pemeliharaan')
            ->call('save');

        $this->assertEquals('1', Setting::firstWhere('key', 'system_banner_active')?->value);
        $this->assertEquals('Sistem dalam pemeliharaan', Setting::firstWhere('key', 'system_banner_message')?->value);
    }

    public function test_save_admin_wa_number_valid(): void
    {
        $this->actingAs($this->admin);

        // Test with a valid 12-digit number starting with 628
        Livewire::test(SystemSettings::class)
            ->set('admin_wa_number', '628123456789')
            ->call('save')
            ->assertHasNoErrors(['admin_wa_number']);

        $this->assertEquals('628123456789', Setting::firstWhere('key', 'admin_wa_number')?->value);

        // Test with empty string
        Livewire::test(SystemSettings::class)
            ->set('admin_wa_number', '')
            ->call('save')
            ->assertHasNoErrors(['admin_wa_number']);

        $this->assertEquals('', Setting::firstWhere('key', 'admin_wa_number')?->value);
    }

    public function test_save_admin_wa_number_invalid_fails_validation(): void
    {
        $this->actingAs($this->admin);

        // Terlalu pendek (628 + 5 digit) tetap gagal walau sudah dinormalisasi
        Livewire::test(SystemSettings::class)
            ->set('admin_wa_number', '62812345')
            ->call('save')
            ->assertHasErrors(['admin_wa_number' => 'regex']);

        // Awalan 0 lalu terlalu pendek (0812 → 62812) tetap gagal
        Livewire::test(SystemSettings::class)
            ->set('admin_wa_number', '0812')
            ->call('save')
            ->assertHasErrors(['admin_wa_number' => 'regex']);
    }

    public function test_save_admin_wa_number_dinormalisasi(): void
    {
        $this->actingAs($this->admin);

        // Awalan 0 → 62
        Livewire::test(SystemSettings::class)
            ->set('admin_wa_number', '08123456789')
            ->call('save')
            ->assertHasNoErrors(['admin_wa_number']);
        $this->assertEquals('628123456789', Setting::firstWhere('key', 'admin_wa_number')?->value);

        // +62 dan pemisah (spasi/strip) dibersihkan
        Livewire::test(SystemSettings::class)
            ->set('admin_wa_number', '+62 812-3456-789')
            ->call('save')
            ->assertHasNoErrors(['admin_wa_number']);
        $this->assertEquals('628123456789', Setting::firstWhere('key', 'admin_wa_number')?->value);
    }

    public function test_save_kirim_notifikasi_sukses(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(SystemSettings::class)
            ->call('save')
            ->assertNotified('Pengaturan disimpan');
    }

    public function test_wa_setting_keys_have_correct_defaults(): void
    {
        $this->assertEquals(800, SettingKey::WaMonthlyCap->default());
        $this->assertEquals(300, SettingKey::WaQuotaWarningThreshold->default());
        $this->assertEquals(120, SettingKey::WaStaggerSeconds->default());
        $this->assertEquals(6, SettingKey::WaCooldownHours->default());
    }

    public function test_isdirty_false_saat_mount_tanpa_perubahan(): void
    {
        $this->actingAs($this->admin);

        $component = Livewire::test(SystemSettings::class);

        $this->assertFalse($component->instance()->isDirty());
    }

    public function test_isdirty_true_setelah_mengubah_nilai(): void
    {
        $this->actingAs($this->admin);

        $component = Livewire::test(SystemSettings::class)
            ->set('grace_period_days', '9');

        $this->assertTrue($component->instance()->isDirty());
    }

    public function test_isdirty_kembali_false_setelah_save(): void
    {
        $this->actingAs($this->admin);

        $component = Livewire::test(SystemSettings::class)
            ->set('grace_period_days', '9')
            ->call('save');

        $this->assertFalse($component->instance()->isDirty());
    }

    public function test_tombol_simpan_pengaturan_muncul_dan_nonaktif_tanpa_perubahan(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(SystemSettings::class)
            ->assertSee('Simpan Pengaturan')
            ->assertSeeHtml('data-testid="save-settings-button"')
            ->assertSeeHtml('disabled');
    }

    public function test_tombol_simpan_pengaturan_aktif_saat_ada_perubahan(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(SystemSettings::class)
            ->set('grace_period_days', '9')
            ->assertSee('Simpan Pengaturan')
            ->assertSeeHtml('data-testid="save-settings-button"');
    }

    public function test_save_stagger_120_detik_valid(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(SystemSettings::class)
            ->set('wa_stagger_seconds', '120')
            ->call('save')
            ->assertHasNoErrors(['wa_stagger_seconds']);

        $this->assertEquals('120', Setting::firstWhere('key', 'wa_stagger_seconds')?->value);
    }

    public function test_threshold_kuota_di_atas_1000_ditolak(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(SystemSettings::class)
            ->set('wa_quota_warning_threshold', '1500')
            ->call('save')
            ->assertHasErrors(['wa_quota_warning_threshold' => 'max']);
    }

    public function test_unit_operator_tidak_dapat_akses(): void
    {
        $unitOperator = User::factory()->create(['is_active' => true]);
        $unitOperator->assignRole('pengisi_data_unit');
        $this->actingAs($unitOperator);

        $this->assertFalse(SystemSettings::canAccess());
    }

    public function test_jam_pengingat_tersimpan(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(SystemSettings::class)
            ->set('push_reminder_first_hour', '14')
            ->set('push_reminder_second_hour', '21')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame(14, Setting::get(SettingKey::PushReminderFirstHour));
        $this->assertSame(21, Setting::get(SettingKey::PushReminderSecondHour));
    }

    /** Pengingat susulan yang lebih pagi dari pengingat pertama tidak akan pernah jalan. */
    public function test_jam_susulan_lebih_pagi_ditolak(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(SystemSettings::class)
            ->set('push_reminder_first_hour', '20')
            ->set('push_reminder_second_hour', '9')
            ->call('save')
            ->assertHasErrors(['push_reminder_second_hour' => 'gt']);
    }

    public function test_jam_di_luar_rentang_ditolak(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(SystemSettings::class)
            ->set('push_reminder_first_hour', '25')
            ->call('save')
            ->assertHasErrors(['push_reminder_first_hour' => 'max']);
    }

    public function test_pengingat_dapat_dimatikan(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(SystemSettings::class)
            ->set('push_reminder_enabled', false)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertFalse(Setting::get(SettingKey::PushReminderEnabled));
    }

    /** Admin harus tahu kalau pengingat menyala tetapi tidak ada penerimanya. */
    public function test_jangkauan_melaporkan_nol_penerima(): void
    {
        $operator = User::factory()->create(['is_active' => true]);
        $operator->assignRole('pengisi_data_unit');

        $reach = (new SystemSettings)->pushReach();

        $this->assertSame(0, $reach['devices']);
        $this->assertSame(0, $reach['reachable']);
        $this->assertGreaterThan(0, $reach['total']);
    }

    public function test_mode_latihan_dapat_dinyalakan_dari_halaman(): void
    {
        Queue::fake();
        $this->actingAs($this->admin);
        $unit = Unit::factory()->create();

        // Argumen data: pada callAction tidak terisi ke form aksi (lihat catatan
        // di AGENTS.md), jadi state di-set manual setelah aksi dipasang.
        Livewire::test(SystemSettings::class)
            ->mountAction('startTrainingMode')
            ->set('mountedActions.0.data.unit_ids', [$unit->id])
            ->set('mountedActions.0.data.backup', 'sudah')
            ->callMountedAction()
            ->assertHasNoActionErrors();

        $this->assertTrue(app(TrainingModeService::class)->isActive());
        Queue::assertNotPushed(BackupBeforeTrainingModeJob::class);
    }

    /**
     * Backup berjalan sebagai job, bukan di dalam request: `backup:run` penuh
     * bisa melewati batas 120 detik PHP-FPM dan membuat halaman menggantung
     * tanpa admin tahu apakah arsipnya terbentuk.
     */
    public function test_mode_latihan_menjadwalkan_backup_otomatis(): void
    {
        Queue::fake();
        $this->actingAs($this->admin);
        $unit = Unit::factory()->create();

        Livewire::test(SystemSettings::class)
            ->mountAction('startTrainingMode')
            ->set('mountedActions.0.data.unit_ids', [$unit->id])
            ->set('mountedActions.0.data.backup', 'otomatis')
            ->callMountedAction()
            ->assertHasNoActionErrors();

        // Urutan penting: backup harus memotret keadaan sebelum peserta
        // menyentuh apa pun, jadi job-lah yang menyalakan mode, bukan sebaliknya.
        // Di sini assert isActive() == false membuktikan mode BELUM dinyalakan
        // di request.
        Queue::assertPushed(BackupBeforeTrainingModeJob::class);
        $this->assertFalse(app(TrainingModeService::class)->isActive());
    }

    /**
     * Nama arsip dibaca dari baris pengaturan yang bisa diubah dari luar alur
     * ini. Karena itu nama divalidasi keras: hanya pola `pre-latihan-*.zip`
     * yang boleh dihapus. Tanpa pagar itu, satu baris pengaturan yang salah
     * isi cukup untuk menghapus arsip backup harian.
     */
    public function test_mode_latihan_menolak_menghapus_nama_arsip_yang_tidak_aman(): void
    {
        $unit = Unit::factory()->create();
        app(TrainingModeService::class)->start([$unit->id]);

        Setting::firstWhere('key', 'training_mode_backup_file')->update(['value' => '../backup-lain.zip']);
        Cache::flush();

        $this->assertFalse(app(TrainingModeService::class)->deleteBackup());
        $this->assertSame('../backup-lain.zip', app(TrainingModeService::class)->backupFile());
    }

    /**
     * Nama arsip yang benar tetapi berkasnya tidak ada tidak boleh dianggap
     * berhasil, dan tidak boleh memunculkan error.
     */
    public function test_mode_latihan_arsip_hilang_tidak_menghentikan_stop(): void
    {
        $unit = Unit::factory()->create();
        app(TrainingModeService::class)->start([$unit->id]);

        Setting::firstWhere('key', 'training_mode_backup_file')->update(['value' => 'pre-latihan-tak-ada.zip']);
        Cache::flush();

        $this->assertFalse(app(TrainingModeService::class)->deleteBackup());
        app(TrainingModeService::class)->stop(purge: false);
        $this->assertFalse(app(TrainingModeService::class)->isActive());
    }

    /**
     * Pilihan backup tidak boleh bisa dilewati. Perubahan peserta pada data
     * lama hanya bisa dipulihkan dari arsip, jadi admin harus memutuskannya
     * secara sadar alih-alih menekan lanjut.
     */
    public function test_mode_latihan_menolak_mulai_tanpa_memilih_backup(): void
    {
        Queue::fake();
        $this->actingAs($this->admin);
        $unit = Unit::factory()->create();

        Livewire::test(SystemSettings::class)
            ->mountAction('startTrainingMode')
            ->set('mountedActions.0.data.unit_ids', [$unit->id])
            ->set('mountedActions.0.data.backup', null)
            ->callMountedAction()
            ->assertHasActionErrors(['backup']);

        $this->assertFalse(app(TrainingModeService::class)->isActive());
    }
}
