# Grace Period Communication + No-Patient UX

**Goal:** Dua UI gap kritis yang belum ada:
1. Grace period tidak dikomunikasikan dengan jelas ke operator (mulai hari ke-1, bukan hari ke-2; hanya teks kecil di bawah kalender; tidak ada completeness stats; tidak ada CTA ke bulan lalu)
2. "Tidak Ada Pasien" (N=0, D=0) tidak bisa diinput secara eksplisit dari `InputHarian` — checkbox hanya ada di `DailyInputForm` yang sudah orphan

**Files yang diubah:** `InputHarian.php`, `input-harian.blade.php`, `MonitoringPengisian.php`, `monitoring-pengisian.blade.php`

**Tidak ada schema change** — semua murni PHP + blade.

---

## Phase A — Grace Period UX (Unit Panel)

### Task 1: Fix `refreshDeadlineHints()` — full grace period + completeness stats

**File:** `app/Filament/Unit/Pages/InputHarian.php`

**Bug saat ini:** Hint muncul `daysRemaining <= 3` → hari ke-1 grace period tidak ada hint (daysRemaining = graceDays-1 = 4 > 3). Completeness tidak ada.

**Step 1: Baca state saat ini**
```bash
sed -n '78,95p' app/Filament/Unit/Pages/InputHarian.php
```

**Step 2: Rewrite `refreshDeadlineHints()`**

Replace seluruh method dengan:
```php
private function refreshDeadlineHints(): void
{
    $today      = today();
    $graceDays  = (int) \App\Models\Setting::where('key', 'grace_period_days')->value('value') ?: 5;
    $deadline   = $today->copy()->startOfMonth()->addDays($graceDays - 1);
    $daysRemaining = $today->diffInDays($deadline, false);

    // Hanya tampil selama grace period aktif (hari ke-1 sampai ke-graceDays bulan ini)
    if ($daysRemaining < 0 || $daysRemaining >= $graceDays) {
        $this->deadlineHints = [];
        return;
    }

    $prevMonth     = $today->copy()->subMonth();
    $prevMonthName = $prevMonth->translatedFormat('F Y');
    $prevYear      = $prevMonth->year;
    $prevMonthNum  = $prevMonth->month;

    // Hitung completeness bulan lalu: hari yang sudah fully/no-patient diisi
    $mappingIds   = \App\Models\IndicatorUnitMapping::where('unit_id', $this->selectedUnitId)->pluck('id');
    $totalMappings = $mappingIds->count();
    $totalDays    = $prevMonth->daysInMonth;

    $filledDays = 0;
    if ($totalMappings > 0) {
        $inputsByDate = \App\Models\DailyInput::whereIn('mapping_id', $mappingIds)
            ->whereYear('input_date', $prevYear)
            ->whereMonth('input_date', $prevMonthNum)
            ->get()
            ->groupBy(fn ($i) => \Carbon\Carbon::parse($i->input_date)->format('Y-m-d'));

        foreach ($inputsByDate as $dateInputs) {
            $count = $dateInputs->unique('mapping_id')->count();
            if ($count >= $totalMappings) {
                $filledDays++;
            }
        }
    }

    $label = $daysRemaining === 0 ? 'HARI INI TERAKHIR!' : "Sisa {$daysRemaining} hari";

    $this->deadlineHints = [[
        'type'         => 'grace',
        'prevMonthName' => $prevMonthName,
        'label'        => $label,
        'filledDays'   => $filledDays,
        'totalDays'    => $totalDays,
        'urgent'       => $daysRemaining <= 1,
    ]];
}
```

**Step 3: Verifikasi tidak ada test yang bergantung pada format lama**
```bash
grep -rn "deadlineHints\|refreshDeadlineHints" tests/
```

**Step 4: Commit**

---

### Task 2: Tambah `goToPrevMonth()` method

**File:** `app/Filament/Unit/Pages/InputHarian.php`

**Step 1: Tambah method setelah `nextMonth()`**
```php
public function goToPrevMonth(): void
{
    $prevMonth = \Carbon\Carbon::parse($this->currentMonth . '-01')->subMonth();
    $this->currentMonth      = $prevMonth->format('Y-m');
    $this->selectedDate      = null;
    $this->selectedMappingId = null;
    $this->inputs            = [];
    $this->refreshCalendar();
}
```

**Step 2: Commit (bersama Task 3)**

---

### Task 3: Redesign grace period banner di blade

**File:** `resources/views/filament/unit/pages/input-harian.blade.php`

**Bug saat ini:** Banner ada di bawah kalender (`@if($deadlineHints)` section), posisi buruk.

**Step 1: Hapus section `SIMPLE ANNOUNCEMENT CARD BELOW CALENDAR`**

Cari dan hapus blok:
```blade
{{-- SIMPLE ANNOUNCEMENT CARD BELOW CALENDAR --}}
@if($deadlineHints)
    ...
@endif
```

**Step 2: Tambah banner di atas kalender (sebelum `<div class="bg-white rounded-xl border...">` kalender)**

Letakkan setelah blok `locked action strip` (`@if(!$currentPeriodOpen)`):

```blade
{{-- GRACE PERIOD BANNER --}}
@if($deadlineHints)
    @php $hint = $deadlineHints[0]; @endphp
    <div class="mb-4 rounded-xl border p-4 shadow-sm
        {{ $hint['urgent'] ? 'bg-red-50 border-red-200' : 'bg-amber-50 border-amber-200' }}">
        <div class="flex items-start justify-between gap-3">
            <div class="flex items-start gap-3">
                <div class="shrink-0 mt-0.5 {{ $hint['urgent'] ? 'text-red-500' : 'text-amber-500' }}">
                    @svg('heroicon-s-clock', 'w-5 h-5')
                </div>
                <div>
                    <p class="text-sm font-bold {{ $hint['urgent'] ? 'text-red-800' : 'text-amber-800' }}">
                        Grace Period {{ $hint['prevMonthName'] }} — {{ $hint['label'] }}
                    </p>
                    <p class="text-xs mt-0.5 {{ $hint['urgent'] ? 'text-red-600' : 'text-amber-600' }}">
                        Data terisi: {{ $hint['filledDays'] }} / {{ $hint['totalDays'] }} hari.
                        Segera lengkapi sebelum periode dikunci otomatis.
                    </p>
                </div>
            </div>
            <button wire:click="goToPrevMonth"
                class="shrink-0 inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-xs font-bold text-white transition shadow-sm
                    {{ $hint['urgent'] ? 'bg-red-500 hover:bg-red-600' : 'bg-amber-500 hover:bg-amber-600' }}">
                @svg('heroicon-s-arrow-left', 'w-3 h-3')
                Lihat Bulan Lalu
            </button>
        </div>
    </div>
@endif
```

**Step 3: Verifikasi di browser — buka InputHarian di hari ke-1 s/d ke-5 bulan (simulasi lewat Tinker jika perlu)**

**Step 4: Commit**

---

### Task 4: Tambah "Tidak Ada Pasien" ke calendar legend

**File:** `resources/views/filament/unit/pages/input-harian.blade.php`

**Step 1: Cari section Legend**
```bash
grep -n "Legend\|Lengkap\|Sebagian\|Kosong" resources/views/filament/unit/pages/input-harian.blade.php
```

**Step 2: Tambah entry sky setelah "Kosong"**
```blade
<span class="flex items-center gap-1"><span class="w-2 h-2 rounded-full bg-sky-400"></span> Tdk Ada Pasien</span>
```

**Step 3: Commit (bersama Task 5 jika sederhana)**

---

## Phase B — No-Patient UX (Unit Panel)

### Task 5: Tambah `no_patient` ke `loadInputs()` + `inputs` array

**File:** `app/Filament/Unit/Pages/InputHarian.php`

**Step 1: Baca `loadInputs()` saat ini**
```bash
sed -n '196,234p' app/Filament/Unit/Pages/InputHarian.php
```

**Step 2: Deteksi no_patient dari existing input**

Di dalam `foreach ($mappings as $mapping)`, setelah `$n` dan `$d` assignment, tambah:
```php
$noPatient = $existing !== null
    && $existing->numerator_value == 0
    && $existing->denominator_value == 0;
```

Tambah `'no_patient' => $noPatient` ke array `$this->inputs[$mapping->id]`.

Full entry array setelah:
```php
$this->inputs[$mapping->id] = [
    'judul'       => $indicator->judul_indikator,
    'unit'        => $unit->code,
    'target'      => $indicator->target_pencapaian,
    'target_type' => $indicator->target_type,
    'n'           => $n,
    'd'           => $d,
    'no_patient'  => $noPatient,
    'notes'       => $existing?->notes ?? '',
    'capaian'     => $capaian,
    'status'      => $status,
];
```

**Step 3: Commit (bersama Task 6)**

---

### Task 6: Update `saveOne()` untuk handle no_patient

**File:** `app/Filament/Unit/Pages/InputHarian.php`

**Step 1: Baca `saveOne()` saat ini**
```bash
sed -n '236,282p' app/Filament/Unit/Pages/InputHarian.php
```

**Step 2: Replace validasi dan save logic**

Replace bagian setelah `$data = $this->inputs[$mappingId] ?? null;`:

```php
$noPatient = (bool) ($data['no_patient'] ?? false);

if ($noPatient) {
    $n = '0';
    $d = '0';
} else {
    $n = $data['n'];
    $d = $data['d'];

    if ($n === '' || $d === '') {
        Notification::make()->title('Isi Numerator dan Denominator')->warning()->send();
        return;
    }

    if ((float) $d > 0 && (float) $n > (float) $d) {
        Notification::make()->title('Numerator tidak boleh melebihi Denominator')->danger()->send();
        return;
    }
}
```

Ganti referensi `$n` dan `$d` di `DailyInput::updateOrCreate` dan kalkulasi capaian dengan variabel baru ini.

Juga update `$this->inputs[$mappingId]` setelah save:
```php
$this->inputs[$mappingId]['no_patient'] = $noPatient;
```

**Step 3: Jalankan test suite**
```bash
docker-compose exec -T app php artisan test --filter=InputHarian
```

**Step 4: Commit**

---

### Task 7: Update blade State 3 — tambah no_patient toggle

**File:** `resources/views/filament/unit/pages/input-harian.blade.php`

**Step 1: Cari State 3 form — setelah label "Numerator (N)"**
```bash
grep -n "Numerator\|Denominator\|no_patient\|noPatient" resources/views/filament/unit/pages/input-harian.blade.php
```

**Step 2: Tambah toggle SEBELUM grid N/D**

Tambahkan di dalam `<div class="bg-white rounded-xl border ...">`, setelah blok judul indikator dan sebelum `<div class="grid grid-cols-2 gap-4">`:

```blade
{{-- No-patient toggle --}}
<label class="flex items-center gap-3 cursor-pointer select-none py-2 px-3 rounded-xl border-2 border-gray-100 hover:border-sky-200 hover:bg-sky-50 transition"
    wire:click="$set('inputs.{{ $selectedMappingId }}.no_patient', !{{ json_encode((bool)($inputs[$selectedMappingId]['no_patient'] ?? false)) }})">
    <div class="relative flex-shrink-0">
        <div class="w-10 h-5 rounded-full transition {{ ($inputs[$selectedMappingId]['no_patient'] ?? false) ? 'bg-sky-500' : 'bg-gray-200' }}"></div>
        <div class="absolute top-0.5 left-0.5 w-4 h-4 bg-white rounded-full shadow transition-transform {{ ($inputs[$selectedMappingId]['no_patient'] ?? false) ? 'translate-x-5' : '' }}"></div>
    </div>
    <div>
        <p class="text-sm font-semibold text-gray-700">Tidak Ada Pasien</p>
        <p class="text-xs text-gray-400">Data akan disimpan sebagai N=0, D=0</p>
    </div>
</label>
```

**Step 3: Wrap grid N/D dengan `wire:show`**

```blade
<div wire:show="!{{ json_encode((bool)($inputs[$selectedMappingId]['no_patient'] ?? false)) }}" class="grid grid-cols-2 gap-4">
    {{-- N dan D input fields — tidak berubah --}}
</div>
```

> **Catatan:** `wire:show` tidak destroy DOM, hanya hide. `wire:model` masih terhubung ke `inputs.X.n` dan `inputs.X.d` meski tersembunyi — aman karena `saveOne()` akan ignore n/d jika `no_patient = true`.

**Step 4: Verifikasi visual di browser — coba toggle, coba save, cek kalender berubah ke sky**

**Step 5: Commit**

---

## Phase C — Admin Grace Period Summary

### Task 8: Tambah grace period summary ke MonitoringPengisian

**File:** `app/Livewire/Admin/MonitoringPengisian.php`

**Step 1: Baca computed graceDays dan currentMonth**
```bash
grep -n "graceDays\|currentMonth\|gracePeriod\|deadline" app/Livewire/Admin/MonitoringPengisian.php | head -20
```

**Step 2: Tambah computed property `gracePeriodStats`**

```php
#[\Livewire\Attributes\Computed]
public function gracePeriodStats(): array
{
    $today     = today();
    $graceDays = $this->graceDays;
    $deadline  = $today->copy()->startOfMonth()->addDays($graceDays - 1);
    $daysLeft  = $today->diffInDays($deadline, false);

    // Tidak dalam grace period
    if ($daysLeft < 0 || $daysLeft >= $graceDays) {
        return [];
    }

    $prevMonth    = $today->copy()->subMonth();
    $prevYear     = $prevMonth->year;
    $prevMonthNum = $prevMonth->month;
    $totalDays    = $prevMonth->daysInMonth;

    $units = \App\Models\Unit::with(['indicatorUnitMappings'])->get();

    $stats = [];
    foreach ($units as $unit) {
        $mappingIds    = $unit->indicatorUnitMappings->pluck('id');
        $totalMappings = $mappingIds->count();
        if ($totalMappings === 0) {
            continue;
        }

        $filledDays = \App\Models\DailyInput::whereIn('mapping_id', $mappingIds)
            ->whereYear('input_date', $prevYear)
            ->whereMonth('input_date', $prevMonthNum)
            ->selectRaw('input_date, COUNT(DISTINCT mapping_id) as cnt')
            ->groupBy('input_date')
            ->having('cnt', '>=', $totalMappings)
            ->count();

        $stats[] = [
            'unit_name'   => $unit->name,
            'unit_code'   => $unit->code,
            'filled_days' => $filledDays,
            'total_days'  => $totalDays,
            'pct'         => $totalDays > 0 ? round($filledDays / $totalDays * 100) : 0,
        ];
    }

    usort($stats, fn ($a, $b) => $a['pct'] <=> $b['pct']); // unit paling kurang di atas

    return [
        'daysLeft'   => $daysLeft,
        'prevMonth'  => $prevMonth->translatedFormat('F Y'),
        'units'      => $stats,
    ];
}
```

**Step 3: Commit (bersama Task 9)**

---

### Task 9: Tampilkan grace period summary di monitoring blade

**File:** `resources/views/livewire/admin/monitoring-pengisian.blade.php`

**Step 1: Cari posisi top of view (sebelum filter/header)**
```bash
head -20 resources/views/livewire/admin/monitoring-pengisian.blade.php
```

**Step 2: Tambah grace period panel di atas grid**

```blade
{{-- GRACE PERIOD ADMIN SUMMARY --}}
@if(!empty($this->gracePeriodStats))
    @php $gps = $this->gracePeriodStats; @endphp
    <div class="mb-6 rounded-xl border border-amber-200 bg-amber-50 p-4 shadow-sm">
        <div class="flex items-center justify-between mb-3">
            <div class="flex items-center gap-2">
                @svg('heroicon-s-clock', 'w-5 h-5 text-amber-600')
                <span class="text-sm font-bold text-amber-800">
                    Grace Period {{ $gps['prevMonth'] }} — Sisa {{ $gps['daysLeft'] }} Hari
                </span>
            </div>
            <span class="text-xs text-amber-600">{{ count($gps['units']) }} unit aktif</span>
        </div>
        <div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-2">
            @foreach($gps['units'] as $u)
                <div class="rounded-lg border px-3 py-2
                    {{ $u['pct'] < 50 ? 'border-red-200 bg-red-50' : ($u['pct'] < 80 ? 'border-amber-200 bg-white' : 'border-green-200 bg-green-50') }}">
                    <p class="text-xs font-bold text-gray-700 truncate">{{ $u['unit_code'] }}</p>
                    <p class="text-xs text-gray-500 truncate">{{ $u['unit_name'] }}</p>
                    <p class="text-sm font-bold mt-1 {{ $u['pct'] < 50 ? 'text-red-600' : ($u['pct'] < 80 ? 'text-amber-600' : 'text-green-600') }}">
                        {{ $u['pct'] }}%
                    </p>
                    <p class="text-xs text-gray-400">{{ $u['filled_days'] }}/{{ $u['total_days'] }} hari</p>
                </div>
            @endforeach
        </div>
    </div>
@endif
```

**Step 3: Verifikasi di browser — simulasi grace period via Tinker**
```php
# Di Tinker: cek apakah gracePeriodStats return data yang benar
# Pastikan section muncul saat dalam grace period, tidak muncul di luar
```

**Step 4: Commit**

---

## Verification Checklist

- [ ] `php artisan test` — semua pass
- [ ] `php artisan tinker` → `today()->startOfMonth()->addDays(0)` (simulasi hari ke-1 grace period) → unit InputHarian tampilkan banner
- [ ] Banner grace period: muncul hari ke-1 (bukan hari ke-2 seperti sebelumnya)
- [ ] Banner grace period: tampilkan "X/Y hari terisi" dengan angka yang benar
- [ ] Tombol "Lihat Bulan Lalu" → navigasi ke bulan sebelumnya
- [ ] Calendar legend: ada entry "Tdk Ada Pasien" (sky)
- [ ] State 3 form: ada toggle "Tidak Ada Pasien"
- [ ] Toggle ON → N/D field hilang
- [ ] Save dengan toggle ON → data tersimpan N=0, D=0
- [ ] Kalender update → hari tersebut jadi warna sky
- [ ] Toggle OFF → N/D field muncul kembali, bisa isi manual
- [ ] Admin MonitoringPengisian: saat grace period → banner summary muncul
- [ ] Admin banner: unit dengan pct rendah di atas, warna merah/kuning/hijau sesuai
- [ ] Di luar grace period → tidak ada banner di unit maupun admin

---

## Notes

- `DailyInputForm.php` + `resources/views/livewire/unit/daily-input-form.blade.php` — **jangan dihapus** dulu. Mungkin masih dipakai di route atau test lain. Scope plan ini hanya `InputHarian`.
- Grace period logic bergantung `settings.grace_period_days` — sudah cached di `MonitoringPengisian` via `#[Computed]`. Di `InputHarian`, query langsung ke DB tiap `refreshDeadlineHints()` — acceptable karena dipanggil saat bulan berganti, bukan tiap detik.
- No-patient toggle pakai `wire:click $set` bukan `wire:model` pada toggle container — lebih predictable karena mengubah nested array key.
