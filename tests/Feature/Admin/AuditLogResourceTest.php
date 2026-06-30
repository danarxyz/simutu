<?php

namespace Tests\Feature\Admin;

use App\Filament\Admin\Resources\AuditLogResource;
use App\Filament\Admin\Resources\AuditLogResource\Pages\ListAuditLogs;
use App\Models\IndicatorValidation;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class AuditLogResourceTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    public function test_admin_audit_log_resource_menampilkan_event_validasi(): void
    {
        $admin = User::factory()->create(['is_active' => true]);
        $admin->assignRole('admin');
        $this->actingAs($admin);

        $activity = Activity::create([
            'log_name' => 'data',
            'description' => 'indicator_approved',
            'subject_type' => IndicatorValidation::class,
            'subject_id' => 123,
            'causer_type' => User::class,
            'causer_id' => $admin->id,
            'properties' => ['subject_label' => 'BOR — Mei 2026'],
        ]);

        Livewire::test(ListAuditLogs::class)
            ->assertSee('Indikator Valid')
            ->assertSee('Validasi Indikator #123')
            ->filterTable('description', 'indicator_approved')
            ->assertCanSeeTableRecords([$activity]);
    }

    public function test_admin_audit_log_resource_read_only(): void
    {
        $admin = User::factory()->create(['is_active' => true]);
        $admin->assignRole('admin');
        $this->actingAs($admin);

        $this->assertTrue(AuditLogResource::canAccess());
        $this->assertFalse(AuditLogResource::canCreate());
        $this->assertFalse(AuditLogResource::canDeleteAny());
    }
}
