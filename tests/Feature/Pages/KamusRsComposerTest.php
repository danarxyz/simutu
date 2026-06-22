<?php

namespace Tests\Feature\Pages;

use App\Models\Book;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class KamusRsComposerTest extends TestCase
{
    use RefreshDatabase;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    private User $admin;

    private Book $book;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create();
        $this->admin->assignRole('admin');
        $this->book = Book::factory()->create(['status' => 'active']);
    }

    public function test_mode_baca_renders_panel_navigasi(): void
    {
        Livewire::actingAs($this->admin)
            ->test(\App\Livewire\KamusRsComposer::class, ['bookId' => $this->book->id])
            ->assertSee('Sampul')
            ->assertSee('Kata Pengantar')
            ->assertSee('Peraturan Direktur')
            ->assertSee('Lembar Pengesahan')
            ->assertSee('Daftar Isi');
    }

    public function test_bab_aktif_default_adalah_sampul(): void
    {
        Livewire::actingAs($this->admin)
            ->test(\App\Livewire\KamusRsComposer::class, ['bookId' => $this->book->id])
            ->assertSet('babAktif', 'sampul');
    }

    public function test_set_bab_aktif(): void
    {
        Livewire::actingAs($this->admin)
            ->test(\App\Livewire\KamusRsComposer::class, ['bookId' => $this->book->id])
            ->call('setBabAktif', 'inm')
            ->assertSet('babAktif', 'inm');
    }

    public function test_buku_archived_tidak_bisa_sunting(): void
    {
        $this->book->update(['status' => 'archived']);

        $component = Livewire::actingAs($this->admin)
            ->test(\App\Livewire\KamusRsComposer::class, ['bookId' => $this->book->id]);

        $this->assertFalse($component->instance()->canEdit());
    }

    public function test_direktur_tidak_bisa_sunting(): void
    {
        $direktur = User::factory()->create();
        $direktur->assignRole('direktur');

        $component = Livewire::actingAs($direktur)
            ->test(\App\Livewire\KamusRsComposer::class, ['bookId' => $this->book->id]);

        $this->assertFalse($component->instance()->canEdit());
    }

    public function test_admin_buku_aktif_bisa_sunting(): void
    {
        $component = Livewire::actingAs($this->admin)
            ->test(\App\Livewire\KamusRsComposer::class, ['bookId' => $this->book->id]);

        $this->assertTrue($component->instance()->canEdit());
    }
}
