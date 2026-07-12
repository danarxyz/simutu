<?php

namespace Tests\Feature;

use App\Models\SignatureRole;
use App\Models\Unit;
use App\Models\User;
use App\Services\ReportSignatureRequirementService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ReportSignatureRequirementServiceTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    public function test_rs_report_is_blocked_when_required_roles_are_missing(): void
    {
        $result = app(ReportSignatureRequirementService::class)->inspect('rs');

        $this->assertFalse($result->isReady());
        $this->assertSame(['role_missing', 'role_missing'], collect($result->issues)->pluck('code')->all());
        $this->assertStringContainsString('Verifikasi', $result->message());
        $this->assertStringContainsString('Mengetahui', $result->message());
    }

    public function test_rs_report_is_ready_with_active_signers_positions_and_files(): void
    {
        $this->createGlobalSigners();

        $result = app(ReportSignatureRequirementService::class)->inspect('rs');

        $this->assertTrue($result->isReady());
        $this->assertSame([], $result->issues);
    }

    public function test_unit_report_requires_a_unit_manager_with_position_and_signature(): void
    {
        $this->createGlobalSigners();
        $unit = Unit::factory()->create();

        $missingManager = app(ReportSignatureRequirementService::class)->inspect('unit', ['unit_id' => $unit->id]);

        $this->assertFalse($missingManager->isReady());
        $this->assertSame('unit_manager_missing', collect($missingManager->issues)->firstWhere('slot', 'disusun_oleh')['code']);

        $manager = User::factory()->create(['signature_path' => 'signatures/manager.png']);
        $manager->assignRole('penanggungjawab_unit');
        $manager->units()->attach($unit, ['jabatan_ttd' => 'Ka. Unit']);
        Storage::disk('local')->put('signatures/manager.png', 'image');

        $ready = app(ReportSignatureRequirementService::class)->inspect('unit', ['unit_id' => $unit->id]);

        $this->assertTrue($ready->isReady());
    }

    public function test_missing_signature_file_returns_actionable_issue(): void
    {
        $this->createGlobalSigners(storeFiles: false);

        $result = app(ReportSignatureRequirementService::class)->inspect('rs');

        $this->assertFalse($result->isReady());
        $this->assertContains('signature_processing', collect($result->issues)->pluck('code')->all());
        $this->assertStringContainsString('belum siap', $result->message());
    }

    private function createGlobalSigners(bool $storeFiles = true): void
    {
        foreach (['verifikasi' => 'Ka. Komite Mutu', 'mengetahui' => 'Direktur'] as $slot => $position) {
            $path = "signatures/{$slot}.png";
            $signer = User::factory()->create(['signature_path' => $path]);

            if ($storeFiles) {
                Storage::disk('local')->put($path, 'image');
            }

            SignatureRole::create([
                'slot' => $slot,
                'user_id' => $signer->id,
                'label_jabatan' => $position,
                'sort_order' => $slot === 'verifikasi' ? 1 : 2,
                'applies_to' => 'all',
            ]);
        }
    }
}
