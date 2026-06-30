<?php

namespace Tests\Feature\Livewire;

use App\Models\Unit;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InputHarianDraftTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_input_harian_page_renders_for_pengisi_data_unit(): void
    {
        $user = User::factory()->create();
        $user->assignRole('pengisi_data_unit');
        $unit = Unit::factory()->create();
        $user->units()->attach($unit->id);

        $this->actingAs($user);

        $response = $this->get('/unit/input-harian');
        $response->assertStatus(200);
    }

    public function test_input_harian_page_contains_draft_autosave_script(): void
    {
        $user = User::factory()->create();
        $user->assignRole('pengisi_data_unit');
        $unit = Unit::factory()->create();
        $user->units()->attach($unit->id);

        $this->actingAs($user);

        $response = $this->get('/unit/input-harian');
        $response->assertStatus(200);
        $response->assertSee('inputHarianDraft');
        $response->assertSee('simutu_draft_inputharian_');
    }
}
