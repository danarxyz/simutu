<?php

namespace Tests\Feature\Admin;

use App\Enums\RevisionStatus;
use App\Filament\Admin\Resources\RevisionRequests\Pages\ListRevisionRequests;
use App\Filament\Admin\Resources\RevisionRequests\Pages\ViewRevisionRequest;
use App\Models\Book;
use App\Models\RevisionRequest;
use App\Models\SubmissionPeriod;
use App\Models\Unit;
use App\Models\User;
use App\Services\WaNotificationService;
use Carbon\Carbon;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Setujui, Tolak, dan Kunci Kembali permintaan revisi hanya untuk admin. */
class RevisionRequestDecisionAccessTest extends TestCase
{
    use RefreshDatabase;

    private Unit $unit;

    private Book $book;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-09 10:00:00');
        Queue::fake();
        Http::preventStrayRequests();
        $this->spy(WaNotificationService::class);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $this->unit = Unit::factory()->create();
        $this->book = Book::factory()->active()->create(['year' => 2026]);
    }

    /** @param  string[]  $roles */
    private function makeUser(array $roles, bool $superadmin = false): User
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->syncRoles($roles);
        // Anggota unit pemilik pengajuan: kasus terburuk, UnitScope tidak menyembunyikan datanya.
        $user->units()->attach($this->unit);

        if ($superadmin) {
            $user->forceFill(['is_superadmin' => true])->save();
        }

        return $user;
    }

    /** @return array{0: RevisionRequest, 1: SubmissionPeriod} */
    private function makeRequest(RevisionStatus $status): array
    {
        $open = $status === RevisionStatus::Approved;
        $period = SubmissionPeriod::factory()->create([
            'book_id' => $this->book->id,
            'unit_id' => $this->unit->id,
            'period_year' => 2026,
            'period_month' => 10,
            'is_open' => $open,
            'open_until' => $open ? now()->addDays(2) : null,
            'locked_at' => $open ? null : now(),
        ]);
        $request = RevisionRequest::factory()->create([
            'submission_period_id' => $period->id,
            'user_id' => $this->makeUser(['pengisi_data_unit'])->id,
            'status' => $status,
        ]);

        return [$request, $period];
    }

    private function openPage(User $user, RevisionRequest $request): Testable
    {
        return Livewire::actingAs($user)->test(ViewRevisionRequest::class, ['record' => $request->id]);
    }

    /** @return array<string, array{0: string[]}> */
    public static function nonAdminRoles(): array
    {
        return [
            'manajemen' => [['manajemen']],
            'manajemen + pj' => [['manajemen', 'penanggungjawab_unit']],
            'pj' => [['penanggungjawab_unit']],
            'pengisi' => [['pengisi_data_unit']],
        ];
    }

    /** @param  string[]  $roles */
    #[DataProvider('nonAdminRoles')]
    public function test_bukan_admin_tidak_bisa_setujui_atau_tolak(array $roles): void
    {
        [$request, $period] = $this->makeRequest(RevisionStatus::Pending);

        $page = $this->openPage($this->makeUser($roles), $request)
            ->assertActionHidden('approve')
            ->assertActionHidden('reject');

        foreach (['approve', 'reject'] as $action) {
            $page->call('mountAction', $action)->assertSet('mountedActions', [])->call('callMountedAction');
        }

        $this->assertSame(RevisionStatus::Pending, $request->fresh()->status);
        $this->assertFalse((bool) $period->fresh()->is_open);
    }

    /** @param  string[]  $roles */
    #[DataProvider('nonAdminRoles')]
    public function test_bukan_admin_tidak_bisa_kunci_kembali(array $roles): void
    {
        [$request, $period] = $this->makeRequest(RevisionStatus::Approved);

        $this->openPage($this->makeUser($roles), $request)
            ->assertActionHidden('force_lock')
            ->call('mountAction', 'force_lock')
            ->assertSet('mountedActions', [])
            ->call('callMountedAction');

        $this->assertTrue((bool) $period->fresh()->is_open);
    }

    /** @return array<string, array{0: string, 1: array<string, string>, 2: RevisionStatus}> */
    public static function decisions(): array
    {
        return [
            'setujui' => ['approve', ['admin_note' => 'silakan'], RevisionStatus::Pending],
            'tolak' => ['reject', ['admin_note' => 'tidak perlu'], RevisionStatus::Pending],
            'kunci kembali' => ['force_lock', ['lock_reason' => 'selesai'], RevisionStatus::Approved],
        ];
    }

    /** @param  array<string, string>  $data */
    #[DataProvider('decisions')]
    public function test_tab_lama_tidak_bisa_memutuskan_setelah_role_admin_dicabut(string $action, array $data, RevisionStatus $status): void
    {
        [$request, $period] = $this->makeRequest($status);
        $user = $this->makeUser(['admin']);
        $page = $this->openPage($user, $request)->call('mountAction', $action);

        foreach ($data as $field => $value) {
            $page->set("mountedActions.0.data.{$field}", $value);
        }

        $user->syncRoles(['manajemen']);
        $page->call('callMountedAction');

        $this->assertSame($status, $request->fresh()->status);
        $this->assertSame($status === RevisionStatus::Approved, (bool) $period->fresh()->is_open);
    }

    /** @return array<string, array{0: bool}> */
    public static function adminKinds(): array
    {
        return ['admin' => [false], 'superadmin' => [true]];
    }

    #[DataProvider('adminKinds')]
    public function test_admin_tetap_bisa_setujui(bool $superadmin): void
    {
        [$request, $period] = $this->makeRequest(RevisionStatus::Pending);

        $this->openPage($this->makeUser(['admin'], $superadmin), $request)
            ->assertActionVisible('approve')
            ->mountAction('approve')
            ->set('mountedActions.0.data.open_until', now()->addDays(2)->toDateTimeString())
            ->set('mountedActions.0.data.admin_note', 'silakan')
            ->callMountedAction()
            ->assertHasNoActionErrors();

        $this->assertSame(RevisionStatus::Approved, $request->fresh()->status);
        $this->assertTrue((bool) $period->fresh()->is_open);
    }

    #[DataProvider('adminKinds')]
    public function test_admin_tetap_bisa_tolak(bool $superadmin): void
    {
        [$request] = $this->makeRequest(RevisionStatus::Pending);

        $this->openPage($this->makeUser(['admin'], $superadmin), $request)
            ->mountAction('reject')
            ->set('mountedActions.0.data.admin_note', 'tidak perlu')
            ->callMountedAction()
            ->assertHasNoActionErrors();

        $this->assertSame(RevisionStatus::Rejected, $request->fresh()->status);
    }

    #[DataProvider('adminKinds')]
    public function test_admin_tetap_bisa_kunci_kembali(bool $superadmin): void
    {
        [$request, $period] = $this->makeRequest(RevisionStatus::Approved);

        $this->openPage($this->makeUser(['admin'], $superadmin), $request)
            ->mountAction('force_lock')
            ->set('mountedActions.0.data.lock_reason', 'selesai')
            ->callMountedAction()
            ->assertHasNoActionErrors();

        $this->assertFalse((bool) $period->fresh()->is_open);
    }

    /**
     * Manajemen yang juga penanggung jawab unit lain terkena UnitScope pada
     * periode pengajuan; halaman harus tetap terbuka baca-saja, bukan error.
     */
    public function test_manajemen_yang_juga_pj_unit_lain_melihat_halaman_baca_saja(): void
    {
        [$request] = $this->makeRequest(RevisionStatus::Pending);

        $viewer = User::factory()->create(['is_active' => true]);
        $viewer->syncRoles(['manajemen', 'penanggungjawab_unit']);
        $viewer->units()->attach(Unit::factory()->create());

        $this->openPage($viewer, $request)
            ->assertSuccessful()
            ->assertSee($this->unit->name)
            ->assertSee('Oktober 2026')
            ->assertSee('Anda hanya dapat melihat pengajuan ini')
            ->assertActionHidden('approve')
            ->assertActionHidden('reject')
            ->assertActionHidden('force_lock');

        $this->assertSame(RevisionStatus::Pending, $request->fresh()->status);
    }

    public function test_manajemen_yang_juga_pj_unit_lain_melihat_unit_dan_periode_di_daftar(): void
    {
        [$request] = $this->makeRequest(RevisionStatus::Pending);

        $viewer = User::factory()->create(['is_active' => true]);
        $viewer->syncRoles(['manajemen', 'penanggungjawab_unit']);
        $viewer->units()->attach(Unit::factory()->create());

        Livewire::actingAs($viewer)
            ->test(ListRevisionRequests::class)
            ->assertSuccessful()
            ->assertCanSeeTableRecords([$request])
            ->assertSee($this->unit->name)
            ->assertSee('Oktober 2026');
    }

    public function test_admin_melihat_halaman_tanpa_petunjuk_baca_saja(): void
    {
        [$request] = $this->makeRequest(RevisionStatus::Pending);

        $this->openPage($this->makeUser(['admin']), $request)
            ->assertSee($this->unit->name)
            ->assertDontSee('Anda hanya dapat melihat pengajuan ini');
    }

    public function test_manajemen_tetap_bisa_membuka_halaman_untuk_melihat(): void
    {
        [$request] = $this->makeRequest(RevisionStatus::Pending);

        $this->openPage($this->makeUser(['manajemen']), $request)
            ->assertSuccessful()
            ->assertSee($this->unit->name);
    }
}
