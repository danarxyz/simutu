<?php

namespace Tests\Feature\Admin;

use App\Filament\Admin\Resources\BookResource;
use App\Filament\Admin\Resources\IndicatorResource;
use App\Filament\Admin\Resources\UnitResource;
use App\Filament\Admin\Resources\UserResource;
use App\Filament\Admin\Resources\WaNotificationRuleResource;
use App\Filament\Admin\Resources\WaTemplateResource;
use App\Models\Book;
use App\Models\Indicator;
use App\Models\Unit;
use App\Models\User;
use App\Models\WaNotificationRule;
use App\Models\WaTemplate;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ManajemenReadonlyTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    private User $manajemen;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->manajemen = User::factory()->create(['is_active' => true]);
        $this->manajemen->assignRole('manajemen');

        $this->admin = User::factory()->create(['is_active' => true]);
        $this->admin->assignRole('admin');

        Filament::setCurrentPanel('admin');
    }

    // -------------------------------------------------------------------------
    // Admin can create/edit/delete
    // -------------------------------------------------------------------------

    public function test_admin_dapat_create_user(): void
    {
        $this->actingAs($this->admin);
        $this->assertTrue(UserResource::canCreate());
    }

    public function test_admin_dapat_edit_unit(): void
    {
        $this->actingAs($this->admin);
        $unit = Unit::factory()->create();
        $this->assertTrue(UnitResource::canEdit($unit));
    }

    // -------------------------------------------------------------------------
    // Manajemen denied create
    // -------------------------------------------------------------------------

    public function test_manajemen_tidak_dapat_create_user(): void
    {
        $this->actingAs($this->manajemen);
        $this->assertFalse(UserResource::canCreate());
    }

    public function test_manajemen_tidak_dapat_create_unit(): void
    {
        $this->actingAs($this->manajemen);
        $this->assertFalse(UnitResource::canCreate());
    }

    public function test_manajemen_tidak_dapat_create_book(): void
    {
        $this->actingAs($this->manajemen);
        $this->assertFalse(BookResource::canCreate());
    }

    public function test_manajemen_tidak_dapat_create_indicator(): void
    {
        $this->actingAs($this->manajemen);
        $this->assertFalse(IndicatorResource::canCreate());
    }

    public function test_manajemen_tidak_dapat_create_wa_template(): void
    {
        $this->actingAs($this->manajemen);
        $this->assertFalse(WaTemplateResource::canCreate());
    }

    public function test_manajemen_tidak_dapat_create_wa_rule(): void
    {
        $this->actingAs($this->manajemen);
        $this->assertFalse(WaNotificationRuleResource::canCreate());
    }

    // -------------------------------------------------------------------------
    // Manajemen denied edit
    // -------------------------------------------------------------------------

    public function test_manajemen_tidak_dapat_edit_user(): void
    {
        $this->actingAs($this->manajemen);
        $user = User::factory()->create();
        $this->assertFalse(UserResource::canEdit($user));
    }

    public function test_manajemen_tidak_dapat_edit_book(): void
    {
        $this->actingAs($this->manajemen);
        $book = Book::factory()->create();
        $this->assertFalse(BookResource::canEdit($book));
    }

    public function test_manajemen_tidak_dapat_edit_indicator(): void
    {
        $this->actingAs($this->manajemen);
        $indicator = Indicator::factory()->create();
        $this->assertFalse(IndicatorResource::canEdit($indicator));
    }

    public function test_manajemen_tidak_dapat_edit_wa_template(): void
    {
        $this->actingAs($this->manajemen);
        $template = WaTemplate::factory()->create();
        $this->assertFalse(WaTemplateResource::canEdit($template));
    }

    // -------------------------------------------------------------------------
    // Manajemen denied delete
    // -------------------------------------------------------------------------

    public function test_manajemen_tidak_dapat_delete_unit(): void
    {
        $this->actingAs($this->manajemen);
        $unit = Unit::factory()->create();
        $this->assertFalse(UnitResource::canDelete($unit));
    }

    public function test_manajemen_tidak_dapat_delete_wa_rule(): void
    {
        $this->actingAs($this->manajemen);
        $rule = WaNotificationRule::factory()->create();
        $this->assertFalse(WaNotificationRuleResource::canDelete($rule));
    }
}
