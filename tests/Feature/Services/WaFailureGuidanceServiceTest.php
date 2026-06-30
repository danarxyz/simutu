<?php

namespace Tests\Feature\Services;

use App\Models\Unit;
use App\Models\WaSendLog;
use App\Services\Wa\WaFailureGuidanceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WaFailureGuidanceServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_maps_permanent_number_failure_to_safe_admin_guidance(): void
    {
        $unit = Unit::factory()->create(['name' => 'Laboratorium']);
        $log = WaSendLog::factory()->create([
            'unit_id' => $unit->id,
            'recipient_name' => 'PIC Laboratorium',
            'error_message' => 'not_registered_wa',
            'status' => 'failed',
        ]);

        $guidance = app(WaFailureGuidanceService::class)->guidance($log->error_message, $log);

        $this->assertSame('nomor', $guidance['category']);
        $this->assertSame('Nomor penerima belum terdaftar di WhatsApp.', $guidance['message']);
        $this->assertSame('Hubungi Manual', $guidance['cta_label']);
        $this->assertFalse($guidance['retryable']);
        $this->assertStringContainsString('Laboratorium', $guidance['impact']);
    }

    public function test_maps_connection_failure_to_retryable_guidance(): void
    {
        $log = WaSendLog::factory()->create([
            'recipient_name' => 'PIC IGD',
            'error_message' => 'connection_error: refused',
            'status' => 'failed',
        ]);

        $guidance = app(WaFailureGuidanceService::class)->guidance($log->error_message, $log);

        $this->assertSame('koneksi', $guidance['category']);
        $this->assertSame('Cek Koneksi', $guidance['cta_label']);
        $this->assertTrue($guidance['retryable']);
    }

    public function test_status_label_separates_retryable_and_permanent_failures(): void
    {
        $service = app(WaFailureGuidanceService::class);

        $temporary = WaSendLog::factory()->make([
            'status' => 'failed',
            'error_message' => 'timeout',
        ]);

        $permanent = WaSendLog::factory()->make([
            'status' => 'failed',
            'error_message' => 'invalid',
        ]);

        $this->assertSame('Gagal Sementara', $service->statusLabel($temporary));
        $this->assertSame('Perlu Perbaikan Data', $service->statusLabel($permanent));
    }

    public function test_status_label_names_sending_state_in_indonesian(): void
    {
        $service = app(WaFailureGuidanceService::class);

        $log = WaSendLog::factory()->make(['status' => 'sending']);

        $this->assertSame('Sedang Dikirim', $service->statusLabel($log));
    }

    public function test_status_description_matches_non_failure_status(): void
    {
        $service = app(WaFailureGuidanceService::class);

        $sent = WaSendLog::factory()->make(['status' => 'sent', 'error_message' => null]);
        $cancelled = WaSendLog::factory()->make(['status' => 'cancelled', 'error_message' => null]);

        $this->assertSame('Pesan terkonfirmasi terkirim ke WhatsApp penerima.', $service->statusDescription($sent));
        $this->assertSame('Pengiriman dibatalkan sebelum selesai dikirim.', $service->statusDescription($cancelled));
    }

    public function test_status_description_uses_failure_guidance_for_failed_status(): void
    {
        $service = app(WaFailureGuidanceService::class);

        $failed = WaSendLog::factory()->make([
            'status' => 'failed',
            'error_message' => 'not_registered_wa',
        ]);

        $this->assertSame('Nomor penerima belum terdaftar di WhatsApp.', $service->statusDescription($failed));
    }

    public function test_source_label_is_admin_scheduler_retry_or_template_test(): void
    {
        $service = app(WaFailureGuidanceService::class);

        $this->assertSame('Uji Template', $service->sourceLabel(WaSendLog::factory()->make(['is_test' => true])));
        $this->assertSame('Kirim Ulang', $service->sourceLabel(WaSendLog::factory()->make(['retried_from_log_id' => 10])));
        $this->assertSame('Dikirim Admin', $service->sourceLabel(WaSendLog::factory()->make(['trigger_label' => 'manual'])));
        $this->assertSame('Otomatis dari Jadwal', $service->sourceLabel(WaSendLog::factory()->make(['trigger_label' => 'scheduler'])));
    }

    public function test_source_label_distinguishes_scheduled_event_and_manual(): void
    {
        $service = app(WaFailureGuidanceService::class);

        // Terjadwal: event GracePeriodReminder (mode scheduled), tanpa pemicu user
        $scheduled = WaSendLog::factory()->make([
            'trigger_label' => 'grace_period_reminder',
            'triggered_by_user_id' => null,
        ]);
        $this->assertSame('Otomatis dari Jadwal', $service->sourceLabel($scheduled));

        // Otomatis karena kejadian: event SubmissionLocked (mode automatic), tanpa pemicu user
        $eventDriven = WaSendLog::factory()->make([
            'trigger_label' => 'submission_locked',
            'triggered_by_user_id' => null,
        ]);
        $this->assertSame('Otomatis Sistem', $service->sourceLabel($eventDriven));

        // Dikirim admin: ada pemicu user, walau label event apa pun
        $manual = WaSendLog::factory()->make([
            'trigger_label' => 'manual_reminder_livewire',
            'triggered_by_user_id' => 99,
        ]);
        $this->assertSame('Dikirim Admin', $service->sourceLabel($manual));
    }

    public function test_message_detail_view_renders_human_guidance(): void
    {
        $log = WaSendLog::factory()->create([
            'recipient_name' => 'PIC Laboratorium',
            'error_message' => 'not_registered_wa',
            'status' => 'failed',
        ]);

        $html = view('filament.admin.components.wa-message-detail', ['record' => $log])->render();

        $this->assertStringContainsString('Panduan Perbaikan', $html);
        $this->assertStringContainsString('Nomor penerima belum terdaftar di WhatsApp.', $html);
        $this->assertStringContainsString('Hubungi PIC melalui kanal lain atau ganti nomor WhatsApp.', $html);
    }
}
