<?php

namespace Tests\Feature\Pages;

use App\Enums\ExportStatus;
use App\Jobs\ExportKamusPdfJob;
use App\Models\Book;
use App\Models\BookKamusSection;
use App\Models\Export;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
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

    public function test_manajemen_tidak_bisa_sunting(): void
    {
        $manajemen = User::factory()->create();
        $manajemen->assignRole('manajemen');

        $component = Livewire::actingAs($manajemen)
            ->test(\App\Livewire\KamusRsComposer::class, ['bookId' => $this->book->id]);

        $this->assertFalse($component->instance()->canEdit());
    }

    public function test_admin_buku_aktif_bisa_sunting(): void
    {
        $component = Livewire::actingAs($this->admin)
            ->test(\App\Livewire\KamusRsComposer::class, ['bookId' => $this->book->id]);

        $this->assertTrue($component->instance()->canEdit());
    }

    public function test_simpan_bab_sampul_creates_record(): void
    {
        Livewire::actingAs($this->admin)
            ->test(\App\Livewire\KamusRsComposer::class, ['bookId' => $this->book->id])
            ->set('editKontenSampul', '<h1>Kamus Profil Mutu</h1>')
            ->call('simpanBab', 'sampul');

        $this->assertDatabaseHas('book_kamus_sections', [
            'book_id'     => $this->book->id,
            'jenis_kamus' => 'rs',
            'unit_id'     => null,
            'kunci_bab'   => 'sampul',
            'konten'      => '<h1>Kamus Profil Mutu</h1>',
        ]);
    }

    public function test_simpan_bab_updates_existing(): void
    {
        BookKamusSection::create([
            'book_id'     => $this->book->id,
            'jenis_kamus' => 'rs',
            'unit_id'     => null,
            'kunci_bab'   => 'pengantar',
            'konten'      => '<p>Lama</p>',
        ]);

        Livewire::actingAs($this->admin)
            ->test(\App\Livewire\KamusRsComposer::class, ['bookId' => $this->book->id])
            ->set('editKontenPengantar', '<p>Baru</p>')
            ->call('simpanBab', 'pengantar');

        $this->assertDatabaseHas('book_kamus_sections', ['kunci_bab' => 'pengantar', 'konten' => '<p>Baru</p>']);
        $this->assertDatabaseCount('book_kamus_sections', 1);
    }

    public function test_simpan_bab_ditolak_jika_bukan_admin(): void
    {
        $manajemen = User::factory()->create();
        $manajemen->assignRole('manajemen');

        Livewire::actingAs($manajemen)
            ->test(\App\Livewire\KamusRsComposer::class, ['bookId' => $this->book->id])
            ->set('editKontenSampul', '<h1>Tidak Boleh</h1>')
            ->call('simpanBab', 'sampul');

        $this->assertDatabaseMissing('book_kamus_sections', ['book_id' => $this->book->id]);
    }

    public function test_terbitkan_dispatches_job_dan_creates_export(): void
    {
        Queue::fake();

        Livewire::actingAs($this->admin)
            ->test(\App\Livewire\KamusRsComposer::class, ['bookId' => $this->book->id])
            ->call('terbitkan');

        $this->assertDatabaseHas('exports', [
            'user_id' => $this->admin->id,
            'type'    => 'kamus_rs',
        ]);

        Queue::assertPushed(ExportKamusPdfJob::class);
    }

    public function test_terbitkan_ditolak_jika_bukan_admin(): void
    {
        Queue::fake();

        $manajemen = User::factory()->create();
        $manajemen->assignRole('manajemen');

        Livewire::actingAs($manajemen)
            ->test(\App\Livewire\KamusRsComposer::class, ['bookId' => $this->book->id])
            ->call('terbitkan');

        $this->assertDatabaseCount('exports', 0);
        Queue::assertNotPushed(ExportKamusPdfJob::class);
    }

}
