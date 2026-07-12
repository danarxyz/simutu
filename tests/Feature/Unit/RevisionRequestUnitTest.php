<?php

namespace Tests\Feature\Unit;

use App\Filament\Unit\Resources\RevisionRequestResource\Pages\CreateRevisionRequest;
use App\Filament\Unit\Resources\RevisionRequestResource\Pages\ListRevisionRequests;
use App\Models\Book;
use App\Models\RevisionRequest;
use App\Models\SubmissionPeriod;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class RevisionRequestUnitTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    private function scaffoldOperator(): array
    {
        $unit = Unit::factory()->create();
        $operator = User::factory()->create(['is_active' => true]);
        $operator->assignRole('pengisi_data_unit');
        $operator->units()->attach($unit);

        $book = Book::factory()->create(['year' => now()->year, 'status' => 'active']);

        return [$unit, $operator, $book];
    }

    private function createLockedPeriod(Unit $unit, Book $book, int $month = 1): SubmissionPeriod
    {
        return SubmissionPeriod::create([
            'book_id' => $book->id,
            'unit_id' => $unit->id,
            'period_month' => $month,
            'period_year' => now()->year,
            'is_open' => false,
        ]);
    }

    public function test_operator_dapat_list_revision_requests_unitnya(): void
    {
        [$unit, $operator, $book] = $this->scaffoldOperator();
        $this->actingAs($operator);
        Filament::setCurrentPanel('unit');

        $period = $this->createLockedPeriod($unit, $book);
        RevisionRequest::create([
            'submission_period_id' => $period->id,
            'user_id' => $operator->id,
            'reason' => 'Lupa input kemarin.',
            'status' => 'pending',
        ]);

        Livewire::test(ListRevisionRequests::class)
            ->assertSuccessful()
            ->assertCountTableRecords(1);
    }

    public function test_operator_tidak_lihat_revision_request_unit_lain(): void
    {
        [, $operator, $book] = $this->scaffoldOperator();
        $this->actingAs($operator);
        Filament::setCurrentPanel('unit');

        // Revision request milik unit lain
        $otherUnit = Unit::factory()->create();
        $otherPeriod = SubmissionPeriod::create([
            'book_id' => $book->id,
            'unit_id' => $otherUnit->id,
            'period_month' => 2,
            'period_year' => now()->year,
            'is_open' => false,
        ]);
        // Observer crashes because UnitScope filters out otherPeriod for this operator —
        // bypass events to seed the isolation fixture directly.
        RevisionRequest::withoutEvents(function () use ($otherPeriod, $operator) {
            RevisionRequest::create([
                'submission_period_id' => $otherPeriod->id,
                'user_id' => $operator->id,
                'reason' => 'Unit lain punya.',
                'status' => 'pending',
            ]);
        });

        Livewire::test(ListRevisionRequests::class)
            ->assertSuccessful()
            ->assertCountTableRecords(0);
    }

    public function test_operator_dapat_create_revision_request(): void
    {
        [$unit, $operator, $book] = $this->scaffoldOperator();
        $this->actingAs($operator);
        Filament::setCurrentPanel('unit');

        $period = $this->createLockedPeriod($unit, $book);

        Livewire::test(CreateRevisionRequest::class)
            ->set('data.unit_id', $unit->id)
            ->set('data.submission_period_id', $period->id)
            ->set('data.reason', 'Sistem down kemarin tidak bisa input data.')
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('revision_requests', [
            'submission_period_id' => $period->id,
            'user_id' => $operator->id,
            'status' => 'pending',
        ]);
    }

    public function test_operator_tidak_bisa_create_revision_request_untuk_unit_lain(): void
    {
        [$unit, $operator, $book] = $this->scaffoldOperator();
        $this->actingAs($operator);
        Filament::setCurrentPanel('unit');

        $otherUnit = Unit::factory()->create();
        $otherPeriod = SubmissionPeriod::create([
            'book_id' => $book->id,
            'unit_id' => $otherUnit->id,
            'period_month' => 3,
            'period_year' => now()->year,
            'is_open' => false,
        ]);

        // Set unit_id (milik operator) agar required validation pass, sehingga
        // mutateFormDataBeforeCreate() dipanggil dan ownership check bisa diuji.
        Livewire::test(CreateRevisionRequest::class)
            ->set('data.unit_id', $unit->id)
            ->set('data.submission_period_id', $otherPeriod->id)
            ->set('data.reason', 'Coba akses unit lain.')
            ->call('create')
            ->assertHasFormErrors(['submission_period_id']);

        $this->assertDatabaseMissing('revision_requests', [
            'submission_period_id' => $otherPeriod->id,
        ]);
    }

    public function test_revision_request_reason_minimal_10_karakter(): void
    {
        [$unit, $operator, $book] = $this->scaffoldOperator();
        $this->actingAs($operator);
        Filament::setCurrentPanel('unit');

        $period = $this->createLockedPeriod($unit, $book);

        Livewire::test(CreateRevisionRequest::class)
            ->set('data.unit_id', $unit->id)
            ->set('data.submission_period_id', $period->id)
            ->set('data.reason', 'Pendek')
            ->call('create')
            ->assertHasFormErrors(['reason']);
    }

    public function test_approved_request_tampilkan_status_disetujui(): void
    {
        [$unit, $operator, $book] = $this->scaffoldOperator();
        $this->actingAs($operator);
        Filament::setCurrentPanel('unit');

        $period = $this->createLockedPeriod($unit, $book);
        RevisionRequest::create([
            'submission_period_id' => $period->id,
            'user_id' => $operator->id,
            'reason' => 'Minta buka periode.',
            'status' => 'approved',
        ]);

        Livewire::test(ListRevisionRequests::class)
            ->assertSuccessful()
            ->assertSeeText('Disetujui');
    }

    public function test_operator_dapat_membuka_catatan_admin_lengkap_dari_daftar(): void
    {
        [$unit, $operator, $book] = $this->scaffoldOperator();
        $this->actingAs($operator);
        Filament::setCurrentPanel('unit');

        $period = $this->createLockedPeriod($unit, $book);
        $note = "Baris pertama catatan admin.\nBaris kedua berisi penjelasan lengkap yang melewati lima puluh karakter.";
        $request = RevisionRequest::create([
            'submission_period_id' => $period->id,
            'user_id' => $operator->id,
            'reason' => 'Minta buka periode untuk koreksi data.',
            'status' => 'rejected',
            'admin_note' => $note,
        ]);

        Livewire::test(ListRevisionRequests::class)
            ->assertTableActionVisible('lihat_catatan', $request)
            ->assertTableActionExists('lihat_catatan', function ($action): bool {
                $content = $action->getModalContent()?->toHtml() ?? '';

                return str_contains($content, 'whitespace-pre-wrap break-words')
                    && str_contains($content, e('Baris pertama catatan admin.'))
                    && str_contains($content, e('Baris kedua berisi penjelasan lengkap yang melewati lima puluh karakter.'))
                    && str_contains($content, '<br />');
            }, $request);
    }

    public function test_aksi_lihat_catatan_disembunyikan_jika_catatan_admin_kosong(): void
    {
        [$unit, $operator, $book] = $this->scaffoldOperator();
        $this->actingAs($operator);
        Filament::setCurrentPanel('unit');

        $period = $this->createLockedPeriod($unit, $book);
        $request = RevisionRequest::create([
            'submission_period_id' => $period->id,
            'user_id' => $operator->id,
            'reason' => 'Minta buka periode untuk koreksi data.',
            'status' => 'pending',
            'admin_note' => null,
        ]);

        Livewire::test(ListRevisionRequests::class)
            ->assertTableActionHidden('lihat_catatan', $request);
    }
}
