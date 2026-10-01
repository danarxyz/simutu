<?php

namespace Tests\Feature\Auth;

use App\Enums\WaEventType;
use App\Jobs\SendPushNotificationJob;
use App\Jobs\SendWaMessageJob;
use App\Models\Unit;
use App\Models\User;
use App\Models\WaNotificationRule;
use App\Models\WaTemplate;
use App\Services\WaNotificationService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class WaOptOutProfileTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    public function test_unit_operator_can_toggle_wa_opt_out(): void
    {
        $user = User::factory()->create(['wa_opt_out' => false])->assignRole('pengisi_data_unit');

        $user->update(['wa_opt_out' => true]);
        $user->refresh();

        $this->assertTrue($user->wa_opt_out);
    }

    public function test_opted_out_user_not_in_wa_recipients(): void
    {
        config(['services.kaiwa.api_key' => 'test-key', 'services.kaiwa.device_id' => '01HZDEVICE0000000000000000']);
        Queue::fake();

        $pic = User::factory()->create(['phone_number' => '081234567890', 'wa_opt_out' => true]);
        $unit = Unit::factory()->create(['pic_user_id' => $pic->id]);
        $template = WaTemplate::factory()->forEvent(WaEventType::SubmissionOpened)->create(['body' => 'test']);
        WaNotificationRule::factory()->create([
            'wa_template_id' => $template->id,
            'recipients' => ['type' => 'pic'],
        ]);

        app(WaNotificationService::class)
            ->dispatchForUnit(WaEventType::SubmissionOpened, $unit, []);

        Queue::assertNotPushed(SendWaMessageJob::class);
    }

    /**
     * Toggle di halaman Profil berlabel "Terima notifikasi WhatsApp", dan notifikasi
     * aplikasi punya sakelarnya sendiri per perangkat. Menolak WhatsApp karena tidak
     * mau diganggu di ruang pribadi bukan berarti menolak diberi tahu di dalam
     * aplikasi, jadi menyenyapkan keduanya sekaligus akan membuat pengguna melewatkan
     * pengingat yang tidak pernah ia tolak.
     */
    public function test_opted_out_user_still_receives_app_notification(): void
    {
        config(['services.kaiwa.api_key' => 'test-key', 'services.kaiwa.device_id' => '01HZDEVICE0000000000000000']);
        Queue::fake();

        $pic = User::factory()->create(['phone_number' => '081234567890', 'wa_opt_out' => true]);
        $unit = Unit::factory()->create(['pic_user_id' => $pic->id]);
        $template = WaTemplate::factory()->forEvent(WaEventType::SubmissionOpened)->create(['body' => 'test']);
        WaNotificationRule::factory()->create([
            'wa_template_id' => $template->id,
            'recipients' => ['type' => 'pic'],
        ]);

        app(WaNotificationService::class)
            ->dispatchForUnit(WaEventType::SubmissionOpened, $unit, []);

        Queue::assertPushed(SendPushNotificationJob::class, fn ($job) => $job->userIds === [$pic->id]);
    }
}
