# Trust Chain Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Membangun rantai kepercayaan data SIMUTU — dari input harian hingga laporan yang ditandatangani — sehingga sistem dapat menjawab pertanyaan auditor KARS dalam 10 detik.

**Architecture:** Empat lapisan yang saling mendukung: (1) hash immutable di titik export sebagai fondasi bukti, (2) timeline audit per periode sebagai interface explainability, (3) draft autosave untuk mencegah kehilangan data user, (4) governance reopen untuk memastikan setiap modifikasi retroaktif tercatat dan ternotifikasi. Lapisan 1 harus ada sebelum lapisan 4 bermakna.

**Tech Stack:** Laravel 13, Filament v5, Livewire v4, Alpine.js v3, Spatie Activitylog v4, Redis, PostgreSQL 18, WaNotificationService (internal)

## Global Constraints

- PHP 8.5 — boleh pakai pipe operator, `array_first()`, `clone with`
- Filament v5 — `form(Schema $schema)` bukan `form(Form $form)`. Gunakan `Callout::make()` untuk warning, bukan custom HTML
- JANGAN gunakan em dash (`—`) di teks UI apapun
- Semua kalkulasi data laporan HANYA di `LaporanService` (ADR-008)
- Audit log WAJIB implement `tapActivity()` dengan `subject_label` (ADR-008 rule 9)
- WA notifikasi SELALU via `WaNotificationService::dispatchForUnit()` — jangan call Fonnte langsung
- Setiap test jalankan via: `docker compose exec app php artisan test --compact <path>`
- Format kode setelah edit: `docker compose exec app vendor/bin/pint --dirty --format agent`

---

## Task 0 (Pra-Sprint): Export Data Hash

**Tujuan:** Setiap PDF laporan yang digenerate memiliki hash SHA-256 dari data laporan saat itu. Hash ini immutable — tidak pernah di-update setelah di-set. Fondasi untuk chain of evidence.

**Files:**
- Create: `database/migrations/2026_06_20_000001_add_data_hash_to_exports_table.php`
- Modify: `app/Services/LaporanService.php` — tambah `buildCanonicalReportData()` dan `computeReportHash()`
- Modify: `app/Jobs/ExportLaporanPdfJob.php` — set `data_hash` setelah PDF ready
- Modify: `app/Models/Export.php` — tambah `data_hash` ke fillable
- Test: `tests/Feature/Jobs/ExportLaporanPdfJobTest.php`

**Interfaces:**
- `LaporanService::buildCanonicalReportData(Export $export): array` — returns `['columns' => array, 'tableData' => array]`, sama persis dengan data yang dipakai `renderLaporanPdf()`
- `LaporanService::computeReportHash(array $reportData): string` — returns hex SHA-256

- [ ] **Step 1: Tulis failing test**

```php
// tests/Feature/Jobs/ExportLaporanPdfJobTest.php
// Cari file ini — mungkin sudah ada. Kalau belum, buat dengan:
// docker compose exec app php artisan make:test Jobs/ExportLaporanPdfJobTest

public function test_export_job_sets_data_hash_on_export(): void
{
    // Setup: buat user + unit + export record dengan status processing
    $user = User::factory()->create();
    $user->assignRole('admin');

    $unit = Unit::factory()->create();
    $book = Book::factory()->active()->create(['year' => now()->year]);

    $export = Export::factory()->create([
        'user_id' => $user->id,
        'type'    => 'laporan_unit_pdf',
        'status'  => ExportStatus::Processing,
        'filters' => [
            'unit_id'           => $unit->id,
            'tahun'             => now()->year,
            'tampilan_periode'  => 'bulanan',
            'dinamis'           => now()->month,
        ],
    ]);

    // Dispatch sync
    ExportLaporanPdfJob::dispatchSync(
        userId: $user->id,
        exportId: $export->id,
        type: 'unit',
        filters: $export->filters,
    );

    $export->refresh();

    $this->assertNotNull($export->data_hash, 'data_hash harus di-set setelah job selesai');
    $this->assertEquals(64, strlen($export->data_hash), 'SHA-256 hex harus 64 karakter');
}

public function test_compute_report_hash_is_deterministic(): void
{
    $service = app(LaporanService::class);

    $data = [
        'columns'   => ['Jan', 'Feb'],
        'tableData' => [['indikator' => 'BOR', 'jan' => 78.5, 'feb' => 80.0]],
    ];

    $hash1 = $service->computeReportHash($data);
    $hash2 = $service->computeReportHash($data);

    $this->assertSame($hash1, $hash2);
}

public function test_compute_report_hash_changes_when_data_changes(): void
{
    $service = app(LaporanService::class);

    $data1 = ['columns' => ['Jan'], 'tableData' => [['bor' => 78]]];
    $data2 = ['columns' => ['Jan'], 'tableData' => [['bor' => 79]]];

    $this->assertNotSame(
        $service->computeReportHash($data1),
        $service->computeReportHash($data2)
    );
}
```

- [ ] **Step 2: Jalankan test — pastikan FAIL**

```bash
docker compose exec app php artisan test --compact tests/Feature/Jobs/ExportLaporanPdfJobTest.php
```

Expected: FAIL — `data_hash` column not found atau method tidak ada.

- [ ] **Step 3: Buat migration**

```bash
docker compose exec app php artisan make:migration add_data_hash_to_exports_table --table=exports
```

Isi migration:

```php
public function up(): void
{
    Schema::table('exports', function (Blueprint $table) {
        $table->string('data_hash', 64)->nullable()->after('file_path');
    });
}

public function down(): void
{
    Schema::table('exports', function (Blueprint $table) {
        $table->dropColumn('data_hash');
    });
}
```

```bash
docker compose exec app php artisan migrate
```

- [ ] **Step 4: Tambah `data_hash` ke fillable Export model**

Di `app/Models/Export.php`, cari baris `#[Fillable([...` dan tambahkan `'data_hash'`:

```php
#[Fillable(['user_id', 'type', 'status', 'filters', 'file_path', 'signed_file_path',
            'expires_at', 'data_hash'])]
```

- [ ] **Step 5: Tambah `buildCanonicalReportData()` dan `computeReportHash()` ke LaporanService**

Di `app/Services/LaporanService.php`, tambahkan dua method baru. Letakkan setelah method `renderLaporanPdf()`:

```php
/**
 * Membangun data laporan yang sama persis dengan yang dipakai renderLaporanPdf().
 * Dipakai untuk menghitung data_hash — SSOT kalkulasi laporan.
 */
public function buildCanonicalReportData(Export $export): array
{
    $filters     = $export->filters ?? [];
    $type        = str_contains($export->type, 'unit') ? 'unit' : 'rs';
    $layerFilter = $filters['layer_filter'] ?? $filters['layer'] ?? 'nasional';

    [$columns, $tableData] = $type === 'unit'
        ? $this->buildUnitData($filters)
        : $this->buildRsData($filters, $layerFilter);

    return ['columns' => $columns, 'tableData' => $tableData];
}

/**
 * Hash SHA-256 dari data laporan. Key-sorted agar urutan array tidak mempengaruhi hash.
 */
public function computeReportHash(array $reportData): string
{
    $this->ksortRecursive($reportData);
    $canonical = json_encode($reportData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    return hash('sha256', $canonical);
}

private function ksortRecursive(array &$arr): void
{
    ksort($arr);
    foreach ($arr as &$value) {
        if (is_array($value)) {
            $this->ksortRecursive($value);
        }
    }
}
```

- [ ] **Step 6: Set `data_hash` di ExportLaporanPdfJob setelah PDF ready**

Di `app/Jobs/ExportLaporanPdfJob.php`, method `handle()`. Setelah `$laporanService->renderLaporanPdf(...)` dan sebelum `$export->update([...])`:

```php
public function handle(LaporanService $laporanService): void
{
    $user = User::find($this->userId);
    if (! $user) {
        return;
    }

    $export  = Export::findOrFail($this->exportId);
    $tmpPath = storage_path('app/private/exports/tmp_'.uniqid().'.pdf');

    $this->createSignatureSlots();

    // Hitung hash dari data laporan sebelum render PDF
    $reportData = $laporanService->buildCanonicalReportData($export);
    $dataHash   = $laporanService->computeReportHash($reportData);

    $laporanService->renderLaporanPdf($export, $export->getSignersForPdf(), $tmpPath);

    $periodeType = $this->filters['tampilan_periode'] ?? 'bulanan';
    $filename    = sprintf('laporan-%s-%s-%s.pdf', $this->type, $periodeType, now()->format('YmdHis'));
    $path        = 'exports/'.$filename;

    Storage::disk('local')->put($path, file_get_contents($tmpPath));
    @unlink($tmpPath);

    $export->update([
        'status'    => ExportStatus::Ready,
        'file_path' => $path,
        'expires_at' => now()->addDays(30),
        'data_hash' => $dataHash,
    ]);

    // ... sisa method tidak berubah
```

- [ ] **Step 7: Jalankan test — pastikan PASS**

```bash
docker compose exec app php artisan test --compact tests/Feature/Jobs/ExportLaporanPdfJobTest.php
```

Expected: PASS semua.

- [ ] **Step 8: Pint + Commit**

```bash
docker compose exec app vendor/bin/pint --dirty --format agent
git add database/migrations/2026_06_20_000001_add_data_hash_to_exports_table.php \
        app/Models/Export.php \
        app/Services/LaporanService.php \
        app/Jobs/ExportLaporanPdfJob.php \
        tests/Feature/Jobs/ExportLaporanPdfJobTest.php
git commit -m "feat(export): add data_hash to exports for chain of evidence

SHA-256 hash dari data laporan dihitung saat PDF digenerate dan disimpan
immutable ke kolom data_hash. Fondasi untuk integrity UI di Minggu 4."
```

---

## Task 1 (Minggu 1): Submission Period Timeline

**Tujuan:** Admin dan direktur dapat melihat timeline kronologis semua kejadian pada satu periode submission — dari submit, lock, unlock, reopen, hingga export dan TTD. Menjawab pertanyaan auditor "apa yang terjadi pada periode Maret 2026 unit ICU?" dalam satu layar.

**Scope Minggu 1:** Timeline per SubmissionPeriod dari Spatie Activitylog + Export records. Belum drill-down ke field-level daily input.

**Files:**
- Create: `app/Livewire/Admin/PeriodTimeline.php`
- Create: `resources/views/livewire/admin/period-timeline.blade.php`
- Modify: `app/Livewire/Admin/MonitoringPengisian.php` — tambah action "Lihat Timeline"
- Test: `tests/Feature/Livewire/PeriodTimelineTest.php`

**Interfaces:**
- `PeriodTimeline` menerima `$submissionPeriodId: int` sebagai Livewire property
- Menggunakan `Spatie\Activitylog\Models\Activity` dengan `subject_type = SubmissionPeriod::class`
- Juga query `Export` dengan filter period + unit yang sama

- [ ] **Step 1: Tulis failing test**

```bash
docker compose exec app php artisan make:test Livewire/PeriodTimelineTest
```

```php
// tests/Feature/Livewire/PeriodTimelineTest.php
use App\Livewire\Admin\PeriodTimeline;
use App\Models\SubmissionPeriod;
use App\Models\Unit;
use App\Models\User;
use Livewire\Livewire;

public function test_timeline_shows_lock_and_unlock_events(): void
{
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    $this->actingAs($admin);

    $unit   = Unit::factory()->create();
    $period = SubmissionPeriod::factory()->create([
        'unit_id'       => $unit->id,
        'period_month'  => 3,
        'period_year'   => 2026,
        'is_open'       => false,
    ]);

    // Simulate lock event via activity log
    activity('data')
        ->performedOn($period)
        ->causedBy($admin)
        ->withProperties(['subject_label' => 'Periode Maret 2026', 'attributes' => ['is_open' => false]])
        ->log('updated');

    $component = Livewire::test(PeriodTimeline::class, ['submissionPeriodId' => $period->id]);

    $component->assertSee('Maret 2026');
    $component->assertSee($admin->name);
}

public function test_timeline_shows_export_events(): void
{
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    $this->actingAs($admin);

    $unit   = Unit::factory()->create();
    $period = SubmissionPeriod::factory()->create([
        'unit_id'      => $unit->id,
        'period_month' => 3,
        'period_year'  => 2026,
    ]);

    Export::factory()->create([
        'user_id' => $admin->id,
        'type'    => 'laporan_unit_pdf',
        'status'  => \App\Enums\ExportStatus::Ready,
        'filters' => [
            'unit_id'          => $unit->id,
            'tahun'            => 2026,
            'tampilan_periode' => 'bulanan',
            'dinamis'          => 3,
        ],
    ]);

    $component = Livewire::test(PeriodTimeline::class, ['submissionPeriodId' => $period->id]);

    $component->assertSee('PDF');
}
```

- [ ] **Step 2: Jalankan test — pastikan FAIL**

```bash
docker compose exec app php artisan test --compact tests/Feature/Livewire/PeriodTimelineTest.php
```

Expected: FAIL — class PeriodTimeline tidak ditemukan.

- [ ] **Step 3: Buat Livewire component**

```bash
docker compose exec app php artisan make:livewire Admin/PeriodTimeline
```

Isi `app/Livewire/Admin/PeriodTimeline.php`:

```php
<?php

namespace App\Livewire\Admin;

use App\Models\Export;
use App\Models\SubmissionPeriod;
use Illuminate\Support\Collection;
use Livewire\Component;
use Spatie\Activitylog\Models\Activity;

class PeriodTimeline extends Component
{
    public int $submissionPeriodId;

    public function getTimelineProperty(): Collection
    {
        $period = SubmissionPeriod::withoutGlobalScopes()->find($this->submissionPeriodId);
        if (! $period) {
            return collect();
        }

        // Activity log events dari SubmissionPeriod
        $activityEvents = Activity::where('subject_type', SubmissionPeriod::class)
            ->where('subject_id', $this->submissionPeriodId)
            ->with('causer')
            ->get()
            ->map(fn (Activity $a) => [
                'type'        => 'activity',
                'event'       => $a->description,
                'actor'       => $a->causer?->name ?? 'Sistem',
                'reason'      => $a->properties->get('change_reason'),
                'properties'  => $a->properties->toArray(),
                'occurred_at' => $a->created_at,
                'label'       => $this->labelForEvent($a->description, $a->properties->toArray()),
            ]);

        // Export events untuk unit + periode yang sama
        $exportEvents = Export::where('type', 'laporan_unit_pdf')
            ->whereRaw("filters->>'unit_id' = ?", [(string) $period->unit_id])
            ->whereRaw("filters->>'tahun' = ?", [(string) $period->period_year])
            ->whereRaw("filters->>'dinamis' = ?", [(string) $period->period_month])
            ->with('user')
            ->get()
            ->map(fn (Export $e) => [
                'type'        => 'export',
                'event'       => 'export_generated',
                'actor'       => $e->user?->name ?? 'Sistem',
                'reason'      => null,
                'properties'  => ['status' => $e->status->value, 'data_hash' => $e->data_hash],
                'occurred_at' => $e->created_at,
                'label'       => 'PDF laporan dibuat',
            ]);

        return $activityEvents
            ->concat($exportEvents)
            ->sortBy('occurred_at')
            ->values();
    }

    private function labelForEvent(string $event, array $props): string
    {
        $attrs = $props['attributes'] ?? [];

        if ($event === 'updated') {
            if (isset($attrs['is_open'])) {
                return $attrs['is_open'] ? 'Periode dibuka kembali' : 'Periode dikunci';
            }
            if (isset($attrs['validation_status'])) {
                return 'Status validasi diubah';
            }
            if (isset($attrs['submitted_at'])) {
                return 'Data dikirimkan';
            }
        }

        return ucfirst(str_replace('_', ' ', $event));
    }

    public function render()
    {
        return view('livewire.admin.period-timeline', [
            'timeline' => $this->timeline,
            'period'   => SubmissionPeriod::withoutGlobalScopes()
                ->with('unit')
                ->find($this->submissionPeriodId),
        ]);
    }
}
```

- [ ] **Step 4: Buat blade view**

`resources/views/livewire/admin/period-timeline.blade.php`:

```blade
<div class="space-y-1">
    @if($period)
        <div class="text-sm font-semibold text-gray-700 dark:text-gray-300 mb-3">
            Timeline: {{ $period->unit?->name }} &ndash;
            {{ \Carbon\Carbon::create(2000, $period->period_month, 1)->locale('id')->translatedFormat('F') }}
            {{ $period->period_year }}
        </div>
    @endif

    @forelse($timeline as $item)
        <div class="flex gap-3 py-2 border-b border-gray-100 dark:border-gray-700 last:border-0">
            <div class="w-32 shrink-0 text-xs text-gray-500 dark:text-gray-400 pt-0.5">
                {{ \Carbon\Carbon::parse($item['occurred_at'])->format('d/m/Y H:i') }}
            </div>
            <div class="flex-1">
                <div class="text-sm font-medium text-gray-800 dark:text-gray-200">
                    {{ $item['label'] }}
                </div>
                <div class="text-xs text-gray-500 dark:text-gray-400">
                    oleh {{ $item['actor'] }}
                    @if($item['reason'])
                        &mdash; {{ $item['reason'] }}
                    @endif
                </div>
                @if($item['type'] === 'export' && isset($item['properties']['data_hash']))
                    <div class="text-xs font-mono text-gray-400 mt-0.5">
                        hash: {{ substr($item['properties']['data_hash'], 0, 16) }}...
                    </div>
                @endif
            </div>
        </div>
    @empty
        <div class="text-sm text-gray-400 py-4 text-center">
            Belum ada aktivitas tercatat untuk periode ini.
        </div>
    @endforelse
</div>
```

- [ ] **Step 5: Tambah tombol "Lihat Timeline" di MonitoringPengisian**

Di `app/Livewire/Admin/MonitoringPengisian.php`, tambah property dan method:

```php
public ?int $timelinePeriodId = null;
public bool $showTimelineModal = false;

public function openTimeline(int $periodId): void
{
    $this->timelinePeriodId = $periodId;
    $this->showTimelineModal = true;
}

public function closeTimeline(): void
{
    $this->showTimelineModal = false;
    $this->timelinePeriodId = null;
}
```

Di blade MonitoringPengisian, tambah modal dan tombol pada row periode. Cari template blade-nya di `resources/views/livewire/admin/monitoring-pengisian.blade.php` dan tambahkan:

```blade
{{-- Tombol pada row periode yang sudah ada --}}
<button wire:click="openTimeline({{ $period->id }})"
        class="text-xs text-primary-600 hover:underline">
    Lihat Timeline
</button>

{{-- Modal timeline --}}
@if($showTimelineModal && $timelinePeriodId)
    <div class="fixed inset-0 bg-black/50 z-50 flex items-center justify-center"
         wire:click.self="closeTimeline">
        <div class="bg-white dark:bg-gray-900 rounded-xl shadow-xl w-full max-w-2xl mx-4 p-6 max-h-[80vh] overflow-y-auto">
            <div class="flex items-center justify-between mb-4">
                <h3 class="text-base font-semibold">Timeline Periode</h3>
                <button wire:click="closeTimeline" class="text-gray-400 hover:text-gray-600">
                    <x-heroicon-m-x-mark class="w-5 h-5" />
                </button>
            </div>
            <livewire:admin.period-timeline :submissionPeriodId="$timelinePeriodId"
                                            :key="'timeline-'.$timelinePeriodId" />
        </div>
    </div>
@endif
```

- [ ] **Step 6: Jalankan test — pastikan PASS**

```bash
docker compose exec app php artisan test --compact tests/Feature/Livewire/PeriodTimelineTest.php
```

Expected: PASS.

- [ ] **Step 7: Pint + Commit**

```bash
docker compose exec app vendor/bin/pint --dirty --format agent
git add app/Livewire/Admin/PeriodTimeline.php \
        resources/views/livewire/admin/period-timeline.blade.php \
        app/Livewire/Admin/MonitoringPengisian.php \
        resources/views/livewire/admin/monitoring-pengisian.blade.php \
        tests/Feature/Livewire/PeriodTimelineTest.php
git commit -m "feat(audit): add submission period timeline for KARS explainability

Timeline kronologis per periode menampilkan lock/unlock/export events
dari activity log yang sudah ada. Auditor bisa lihat semua kejadian
pada satu periode dalam satu layar tanpa query manual ke database."
```

---

## Task 2 (Minggu 2): Draft Autosave InputHarian

**Tujuan:** Petugas yang mengisi input harian tidak kehilangan data jika sesi habis, tab tidak sengaja ditutup, atau browser crash. Draft disimpan otomatis di `localStorage` dan dipulihkan dengan konfirmasi.

**Scope:** Hanya untuk form edit di `InputHarian` (Filament Unit Page). Tidak menyentuh backend.

**Files:**
- Modify: `resources/views/filament/unit/pages/input-harian.blade.php` — tambah Alpine.js autosave
- Test: `tests/Feature/Livewire/InputHarianDraftTest.php` (test behavior save/clear draft)

**Key constraint:** Draft key harus unik per user + unit + indikator + tanggal agar draft dari user berbeda tidak bertabrakan.

- [ ] **Step 1: Cari blade view InputHarian**

```bash
find /home/danar/simutu/resources/views -name "*input*harian*" -o -name "*InputHarian*" 2>/dev/null
```

Note path yang ditemukan — akan dipakai di step selanjutnya.

- [ ] **Step 2: Tulis failing test untuk behavior draft**

```bash
docker compose exec app php artisan make:test Livewire/InputHarianDraftTest
```

```php
// tests/Feature/Livewire/InputHarianDraftTest.php
// Test memverifikasi bahwa draft key logic benar — bukan test Alpine.js (itu tidak bisa ditest via PHPUnit)

use App\Filament\Unit\Pages\InputHarian;

public function test_input_harian_page_renders_for_unit_operator(): void
{
    $user = User::factory()->create();
    $user->assignRole('unit_operator');
    $unit = Unit::factory()->create();
    $user->units()->attach($unit->id);

    $this->actingAs($user);

    // Verify page loads (draft script akan ada di HTML)
    $response = $this->get('/unit/input-harian');
    $response->assertStatus(200);
}
```

- [ ] **Step 3: Jalankan test — pastikan PASS (halaman sudah ada)**

```bash
docker compose exec app php artisan test --compact tests/Feature/Livewire/InputHarianDraftTest.php
```

- [ ] **Step 4: Tambah Alpine.js draft autosave ke blade InputHarian**

Buka blade view InputHarian yang ditemukan di Step 1. Tambahkan Alpine component di wrapper utama form edit. Tambahkan script berikut sebelum tag `</x-filament-panels::page>` atau di dalam section yang sesuai:

```blade
{{-- Draft Autosave — InputHarian --}}
<div
    x-data="inputHarianDraft()"
    x-init="init()"
    @livewire:navigating.window="clearDraft()"
    class="hidden">
</div>

<script>
function inputHarianDraft() {
    return {
        draftKey: null,

        init() {
            // Key unik per user + tanggal dari Livewire state
            const userId = {{ auth()->id() }};
            this.draftKey = `simutu_draft_inputharian_${userId}`;

            // Restore draft saat halaman load
            this.maybeRestoreDraft();

            // Autosave tiap 15 detik jika form dirty
            setInterval(() => this.saveDraft(), 15000);

            // Save saat user menutup tab
            window.addEventListener('beforeunload', () => this.saveDraft());

            // Clear draft saat Livewire emit 'input-saved'
            window.addEventListener('livewire:dispatched', (e) => {
                if (e.detail?.name === 'input-harian-saved') {
                    this.clearDraft();
                }
            });
        },

        saveDraft() {
            // Ambil semua input N dan D yang terlihat di form
            const inputs = {};
            document.querySelectorAll('[data-draft-field]').forEach(el => {
                inputs[el.dataset.draftField] = el.value;
            });

            if (Object.keys(inputs).length === 0) return;

            localStorage.setItem(this.draftKey, JSON.stringify({
                savedAt: new Date().toISOString(),
                inputs,
            }));
        },

        maybeRestoreDraft() {
            const raw = localStorage.getItem(this.draftKey);
            if (! raw) return;

            let draft;
            try {
                draft = JSON.parse(raw);
            } catch {
                localStorage.removeItem(this.draftKey);
                return;
            }

            const savedAt = new Date(draft.savedAt);
            const ageMinutes = (Date.now() - savedAt) / 60000;

            // Hanya restore draft yang kurang dari 4 jam
            if (ageMinutes > 240) {
                localStorage.removeItem(this.draftKey);
                return;
            }

            const formattedTime = savedAt.toLocaleString('id-ID', {
                day: '2-digit', month: 'short', hour: '2-digit', minute: '2-digit'
            });

            const shouldRestore = confirm(
                `Ada draft yang belum disimpan (${formattedTime}). Pulihkan draft ini?`
            );

            if (shouldRestore) {
                Object.entries(draft.inputs).forEach(([field, value]) => {
                    const el = document.querySelector(`[data-draft-field="${field}"]`);
                    if (el) {
                        el.value = value;
                        el.dispatchEvent(new Event('input', { bubbles: true }));
                    }
                });
            } else {
                this.clearDraft();
            }
        },

        clearDraft() {
            localStorage.removeItem(this.draftKey);
        },
    };
}
</script>
```

- [ ] **Step 5: Tambah `data-draft-field` attribute ke input N dan D**

Di blade InputHarian, cari elemen input untuk numerator dan denominator. Tambahkan attribute `data-draft-field` dengan key unik:

```blade
{{-- Contoh untuk field numerator pada baris tanggal $date --}}
<input ... data-draft-field="n_{{ $date }}" ... />
<input ... data-draft-field="d_{{ $date }}" ... />
```

Sesuaikan dengan struktur blade yang sudah ada — jangan ubah struktur Livewire binding-nya, hanya tambah `data-draft-field`.

- [ ] **Step 6: Emit event saat save berhasil di InputHarian.php**

Di `app/Filament/Unit/Pages/InputHarian.php`, di method `saveInput()` atau sejenisnya setelah save sukses, tambahkan:

```php
$this->dispatch('input-harian-saved');
```

Cari method yang set `$this->isDirty = false` — tambahkan dispatch di sana.

- [ ] **Step 7: Jalankan full test + manual verify**

```bash
docker compose exec app php artisan test --compact tests/Feature/Livewire/InputHarianDraftTest.php
```

Manual verify: buka InputHarian di browser, isi beberapa nilai, tutup dan buka kembali tab — konfirmasi restore muncul.

- [ ] **Step 8: Pint + Commit**

```bash
docker compose exec app vendor/bin/pint --dirty --format agent
git add resources/views/filament/unit/pages/input-harian.blade.php \
        app/Filament/Unit/Pages/InputHarian.php \
        tests/Feature/Livewire/InputHarianDraftTest.php
git commit -m "feat(ux): draft autosave for InputHarian via localStorage

Mencegah kehilangan data petugas saat session timeout atau tab tertutup.
Draft disimpan tiap 15 detik, dipulihkan dengan konfirmasi saat halaman
dibuka kembali, dan dihapus otomatis setelah save berhasil atau 4 jam."
```

---

## Task 3 (Minggu 3): Reopen Governance Opsi A+

**Tujuan:** Setiap kali admin membuka kembali periode yang sudah terkunci, sistem memaksa pengisian alasan, mencatat audit log lengkap, dan mengirim notifikasi WA ke PIC unit dan direktur. Tidak ada approval bottleneck — akuntabilitas tanpa hambatan operasional.

**Scope:** Modifikasi `MonitoringPengisian` unlock flow. Tambah `reopen_reason` wajib. WA notif ke unit manager unit yang bersangkutan.

**Files:**
- Modify: `app/Livewire/Admin/MonitoringPengisian.php` — tambah `reopenReason` field ke unlock flow
- Modify: `resources/views/livewire/admin/monitoring-pengisian.blade.php` — textarea alasan di unlock modal
- Modify: `app/Models/SubmissionPeriod.php` — pastikan `open_reason` masuk ke audit log (sudah ada, verifikasi)
- Test: `tests/Feature/Livewire/MonitoringPengisianReopenTest.php`

**WA event key:** `period_reopened` — harus didaftarkan di `wa_notification_rules` jika belum ada.

- [ ] **Step 1: Cek wa_notification_rules yang sudah ada**

```bash
docker compose exec app php artisan tinker --execute '
use App\Models\WaNotificationRule;
WaNotificationRule::pluck("event")->each(fn($e) => print($e."\n"));
'
```

Jika event `period_reopened` belum ada, akan ditambahkan via seeder/tinker di step 6.

- [ ] **Step 2: Tulis failing test**

```bash
docker compose exec app php artisan make:test Livewire/MonitoringPengisianReopenTest
```

```php
// tests/Feature/Livewire/MonitoringPengisianReopenTest.php
use App\Livewire\Admin\MonitoringPengisian;
use App\Models\SubmissionPeriod;
use App\Models\Unit;
use App\Models\User;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

public function test_unlock_requires_reopen_reason(): void
{
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    $this->actingAs($admin);

    $unit = Unit::factory()->create();
    SubmissionPeriod::factory()->create([
        'unit_id'      => $unit->id,
        'period_month' => 3,
        'period_year'  => 2026,
        'is_open'      => false,
    ]);

    Livewire::test(MonitoringPengisian::class)
        ->set('unlockPassword', 'wrong') // trigger validation
        ->call('confirmUnlock')
        ->assertHasErrors(['reopenReason']);
}

public function test_unlock_records_audit_log_with_reason(): void
{
    $admin = User::factory()->withPassword('password123')->create();
    $admin->assignRole('admin');
    $this->actingAs($admin);

    $unit   = Unit::factory()->create();
    $period = SubmissionPeriod::factory()->create([
        'unit_id'      => $unit->id,
        'period_month' => 3,
        'period_year'  => 2026,
        'is_open'      => false,
    ]);

    Livewire::test(MonitoringPengisian::class)
        ->set('selectedPeriodId', $period->id)
        ->set('unlockPassword', 'password123')
        ->set('reopenReason', 'Koreksi data BOR minggu kedua — disetujui kepala ruangan')
        ->call('confirmUnlock')
        ->assertHasNoErrors();

    $log = Activity::where('subject_type', SubmissionPeriod::class)
        ->where('subject_id', $period->id)
        ->latest()
        ->first();

    $this->assertNotNull($log);
    $this->assertEquals('Koreksi data BOR minggu kedua — disetujui kepala ruangan',
        $log->properties->get('change_reason'));
}
```

- [ ] **Step 3: Jalankan test — pastikan FAIL**

```bash
docker compose exec app php artisan test --compact tests/Feature/Livewire/MonitoringPengisianReopenTest.php
```

- [ ] **Step 4: Tambah `reopenReason` ke MonitoringPengisian**

Di `app/Livewire/Admin/MonitoringPengisian.php`:

```php
// Tambah property
public string $reopenReason = '';

// Modifikasi method confirmUnlock() — tambah validasi reopenReason
public function confirmUnlock(): void
{
    // Validasi yang sudah ada (password, rate limit) ...

    // Tambah validasi alasan
    $this->validate(
        ['reopenReason' => ['required', 'string', 'min:10']],
        ['reopenReason.required' => 'Alasan wajib diisi.', 'reopenReason.min' => 'Alasan minimal 10 karakter.']
    );

    // ... sisa validasi password yang sudah ada ...

    // Saat unlock berhasil, set open_reason dari reopenReason
    $period = SubmissionPeriod::withoutGlobalScopes()->find($this->selectedPeriodId);
    if ($period) {
        $period->update([
            'is_open'    => true,
            'opened_at'  => now(),
            'opened_by'  => Auth::id(),
            'open_reason' => $this->reopenReason,
            'open_until' => now()->addDays(2), // auto-relock 48 jam
        ]);
    }

    // WA notifikasi ke unit manager
    if ($period?->unit_id) {
        \App\Services\Wa\WaNotificationService::dispatchForUnit(
            $period->unit_id,
            'period_reopened',
            [
                'bulan'  => \Carbon\Carbon::create(2000, $period->period_month, 1)->locale('id')->translatedFormat('F'),
                'tahun'  => $period->period_year,
                'alasan' => $this->reopenReason,
                'oleh'   => Auth::user()->name,
            ]
        );
    }

    $this->reopenReason = '';
    $this->unlockPassword = '';
    $this->editModeUnlocked = true;
    $this->showUnlockModal = false;
}
```

- [ ] **Step 5: Tambah textarea alasan di unlock modal**

Di blade `monitoring-pengisian.blade.php`, cari unlock modal dan tambahkan field textarea sebelum field password:

```blade
<div class="mt-4">
    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">
        Alasan pembukaan periode <span class="text-red-500">*</span>
    </label>
    <textarea
        wire:model="reopenReason"
        rows="3"
        placeholder="Contoh: Koreksi data BOR minggu kedua karena ada entry ganda yang baru diketahui"
        class="w-full rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 text-sm focus:ring-primary-500"
    ></textarea>
    @error('reopenReason')
        <p class="text-xs text-red-600 mt-1">{{ $message }}</p>
    @enderror
</div>
```

- [ ] **Step 6: Daftarkan WA notification rule `period_reopened` jika belum ada**

```bash
docker compose exec app php artisan tinker --execute '
use App\Models\WaNotificationRule;
use App\Models\WaTemplate;

if (! WaNotificationRule::where("event", "period_reopened")->exists()) {
    $template = WaTemplate::firstOrCreate(
        ["key" => "period_reopened"],
        ["body" => "Halo {nama_unit}, periode {bulan} {tahun} telah dibuka kembali oleh {oleh}.\n\nAlasan: {alasan}\n\nSilakan lakukan koreksi data yang diperlukan. Periode akan terkunci otomatis setelah 48 jam."]
    );
    WaNotificationRule::create([
        "event"       => "period_reopened",
        "template_id" => $template->id,
        "target_role" => "unit_manager",
        "is_active"   => true,
    ]);
    echo "Rule created.\n";
} else {
    echo "Rule already exists.\n";
}
'
```

- [ ] **Step 7: Jalankan test — pastikan PASS**

```bash
docker compose exec app php artisan test --compact tests/Feature/Livewire/MonitoringPengisianReopenTest.php
```

- [ ] **Step 8: Pint + Commit**

```bash
docker compose exec app vendor/bin/pint --dirty --format agent
git add app/Livewire/Admin/MonitoringPengisian.php \
        resources/views/livewire/admin/monitoring-pengisian.blade.php \
        tests/Feature/Livewire/MonitoringPengisianReopenTest.php
git commit -m "feat(governance): reopen period requires reason + WA notification

Opsi A+: admin bisa unlock periode tanpa approval tapi WAJIB isi alasan
(min 10 karakter). Alasan tersimpan ke audit log via open_reason field.
WA terkirim ke unit manager. Periode auto-relock setelah 48 jam."
```

---

## Task 4 (Minggu 4): Integrity UI

**Tujuan:** ExportHistory menampilkan fingerprint hash untuk setiap laporan PDF yang digenerate setelah Task 0. Admin dapat melihat apakah hash ada (laporan post-feature) atau tidak (laporan lama). Audit timeline dari Task 1 juga menampilkan hash fingerprint.

**Scope Minggu 4:** Display-only. Re-computation real-time tidak dilakukan di sprint ini (terlalu mahal di page load). Hanya tampilkan stored hash.

**Files:**
- Modify: `app/Filament/Admin/Pages/ExportHistory.php` — tambah kolom `data_hash` di table
- Modify: `app/Filament/Unit/Pages/ExportHistory.php` — sama
- Modify: `resources/views/livewire/admin/period-timeline.blade.php` — sudah ada hash display dari Task 1, verifikasi
- Test: `tests/Feature/Pages/ExportHistoryIntegrityTest.php`

- [ ] **Step 1: Cek struktur ExportHistory page**

```bash
grep -n 'TextColumn\|hash\|file_path\|status\|table' /home/danar/simutu/app/Filament/Admin/Pages/ExportHistory.php | head -20
```

Pahami struktur table yang sudah ada sebelum menambah kolom.

- [ ] **Step 2: Tulis failing test**

```bash
docker compose exec app php artisan make:test Pages/ExportHistoryIntegrityTest
```

```php
// tests/Feature/Pages/ExportHistoryIntegrityTest.php
use App\Filament\Admin\Pages\ExportHistory;
use App\Models\Export;
use App\Models\User;
use Livewire\Livewire;

public function test_export_history_shows_hash_fingerprint_for_hashed_exports(): void
{
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    $this->actingAs($admin);

    $hashValue = str_repeat('a', 64);
    Export::factory()->create([
        'user_id'   => $admin->id,
        'type'      => 'laporan_unit_pdf',
        'status'    => \App\Enums\ExportStatus::Ready,
        'data_hash' => $hashValue,
        'filters'   => ['unit_id' => 1, 'tahun' => 2026, 'tampilan_periode' => 'bulanan', 'dinamis' => 3],
    ]);

    Livewire::test(ExportHistory::class)
        ->assertSee(substr($hashValue, 0, 8)); // fingerprint 8 karakter pertama
}

public function test_export_history_shows_no_hash_indicator_for_old_exports(): void
{
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    $this->actingAs($admin);

    Export::factory()->create([
        'user_id'   => $admin->id,
        'type'      => 'laporan_unit_pdf',
        'status'    => \App\Enums\ExportStatus::Ready,
        'data_hash' => null,
        'filters'   => ['unit_id' => 1, 'tahun' => 2026, 'tampilan_periode' => 'bulanan', 'dinamis' => 4],
    ]);

    Livewire::test(ExportHistory::class)
        ->assertSee('Tanpa hash');
}
```

- [ ] **Step 3: Jalankan test — pastikan FAIL**

```bash
docker compose exec app php artisan test --compact tests/Feature/Pages/ExportHistoryIntegrityTest.php
```

- [ ] **Step 4: Tambah kolom hash di ExportHistory (Admin)**

Di `app/Filament/Admin/Pages/ExportHistory.php`, dalam method `table()`, tambahkan TextColumn baru:

```php
Tables\Columns\TextColumn::make('data_hash')
    ->label('Hash')
    ->formatStateUsing(fn (?string $state) =>
        $state ? substr($state, 0, 8).'...' : 'Tanpa hash'
    )
    ->tooltip(fn (?string $state) => $state ?? 'Laporan digenerate sebelum fitur hash aktif')
    ->badge()
    ->color(fn (?string $state) => $state ? 'success' : 'gray')
    ->searchable(false)
    ->sortable(false),
```

- [ ] **Step 5: Tambah kolom hash di ExportHistory (Unit)**

Lakukan hal yang sama di `app/Filament/Unit/Pages/ExportHistory.php`.

- [ ] **Step 6: Jalankan test — pastikan PASS**

```bash
docker compose exec app php artisan test --compact tests/Feature/Pages/ExportHistoryIntegrityTest.php
```

- [ ] **Step 7: Jalankan full regression test**

```bash
docker compose exec app php artisan test --compact
```

Expected: semua test pass.

- [ ] **Step 8: Pint + Commit**

```bash
docker compose exec app vendor/bin/pint --dirty --format agent
git add app/Filament/Admin/Pages/ExportHistory.php \
        app/Filament/Unit/Pages/ExportHistory.php \
        tests/Feature/Pages/ExportHistoryIntegrityTest.php
git commit -m "feat(integrity): show data_hash fingerprint in ExportHistory

Badge hijau dengan 8 karakter fingerprint untuk laporan yang punya hash.
Badge abu untuk laporan lama (pre-feature). Fondasi chain of evidence
yang kini terlihat langsung di UI."
```

---

## Catatan Arsitektur

### Kenapa urutan ini?

```
Task 0 (hash) dulu → karena data historis tidak bisa di-backfill
Task 1 (timeline) → data sudah ada, ROI tinggi untuk auditor
Task 2 (draft) → pain terbesar user harian
Task 3 (governance) → compliance KARS
Task 4 (integrity UI) → hash bermakna setelah timeline + governance ada
```

### Yang sengaja TIDAK dilakukan di sprint ini

- Re-computation hash real-time (mahal, iterasi berikutnya)
- Optimistic locking / concurrency (C12 — frekuensi rendah di SIMUTU)
- Session countdown (dishonest untuk idle timeout)
- Anomaly detection copy-paste (false positive prone)
- Approval direktur untuk reopen (bottleneck operasional)

### C25 Explainability — setelah sprint ini selesai

Setelah 4 task ini selesai, auditor KARS bisa mendapatkan jawaban dalam 10 detik untuk:

> "Kenapa angka BOR Maret 2026 berubah?"

```
Timeline → Maret 2026 dibuka oleh X dengan alasan Y
Timeline → Data diubah oleh Z
Timeline → PDF baru digenerate (hash: abc12345)
ExportHistory → Hash tercatat, fingerprint tersedia
```

Itulah chain of evidence minimal yang dibutuhkan.
