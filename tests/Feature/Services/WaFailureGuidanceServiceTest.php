<?php

namespace Tests\Feature\Services;

use App\Models\Unit;
use App\Models\WaSendLog;
use App\Services\Wa\WaFailureGuidanceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Redis;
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

    public function test_source_label_is_admin_scheduler_retry_or_template_test(): void
    {
        $service = app(WaFailureGuidanceService::class);

        $this->assertSame('Uji Template', $service->sourceLabel(WaSendLog::factory()->make(['is_test' => true])));
        $this->assertSame('Kirim Ulang', $service->sourceLabel(WaSendLog::factory()->make(['retried_from_log_id' => 10])));
        $this->assertSame('Dikirim Admin', $service->sourceLabel(WaSendLog::factory()->make(['trigger_label' => 'manual'])));
        $this->assertSame('Otomatis dari Jadwal', $service->sourceLabel(WaSendLog::factory()->make(['trigger_label' => 'scheduler'])));
    }

    public function test_cooldown_active_guidance_shows_remaining_time_from_redis_ttl(): void
    {
        $log = WaSendLog::factory()->create([
            'recipient_phone' => '6281234567890',
            'error_message' => 'cooldown_active',
            'status' => 'skipped',
        ]);
        Redis::setex('wa_cooldown:6281234567890', 5400, '1'); // 1 jam 30 menit

        $guidance = app(WaFailureGuidanceService::class)->guidance($log->error_message, $log);

        $this->assertSame('kuota', $guidance['category']);
        $this->assertStringContainsString('masa jeda anti-spam', $guidance['message']);
        $this->assertStringContainsString('Coba lagi dalam 1 jam 30 menit.', $guidance['message']);

        Redis::del('wa_cooldown:6281234567890');
    }

    public function test_cooldown_active_guidance_without_ttl_omits_countdown(): void
    {
        $log = WaSendLog::factory()->create([
            'recipient_phone' => '6289999999999',
            'error_message' => 'cooldown_active',
            'status' => 'skipped',
        ]);

        $guidance = app(WaFailureGuidanceService::class)->guidance($log->error_message, $log);

        $this->assertSame('Nomor ini baru saja menerima WA lain, sedang masa jeda anti-spam.', $guidance['message']);
    }

    public function test_daily_quota_guidance_shows_countdown_to_midnight(): void
    {
        $log = WaSendLog::factory()->create([
            'error_message' => 'recipient_daily_quota_exceeded',
            'status' => 'skipped',
        ]);

        $guidance = app(WaFailureGuidanceService::class)->guidance($log->error_message, $log);

        $this->assertStringStartsWith('Batas pengiriman harian tercapai.', $guidance['message']);
        $this->assertStringContainsString('Coba lagi dalam', $guidance['message']);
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
