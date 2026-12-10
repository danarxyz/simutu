<?php

namespace App\Filament\Unit\Resources;

use App\Enums\BookStatus;
use App\Enums\SatuanPengukur;
use App\Enums\SettingKey;
use App\Filament\Unit\Resources\DailyInputResource\Pages;
use App\Models\DailyInput;
use App\Models\IndicatorUnitMapping;
use App\Models\Setting;
use App\Models\SubmissionPeriod;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\HtmlString;

class DailyInputResource extends Resource
{
    protected static ?string $model = DailyInput::class;

    protected static \BackedEnum|string|null $navigationIcon = 'heroicon-o-pencil-square';

    protected static ?string $modelLabel = 'Input Harian';

    protected static ?string $pluralModelLabel = 'Input Harian';

    protected static bool $shouldRegisterNavigation = false;

    public static function getEloquentQuery(): Builder
    {
        $unitIds = Auth::user()->units->pluck('id');

        return parent::getEloquentQuery()
            ->whereHas('mapping', fn (Builder $q) => $q->whereIn('unit_id', $unitIds));
    }

    private static function getOpenPeriodsWithDeadline(): Collection
    {
        $unitIds = Auth::user()->units->pluck('id');
        $graceDays = (int) Setting::get(SettingKey::GracePeriodDays);

        return SubmissionPeriod::whereIn('unit_id', $unitIds)
            ->effectivelyOpen()
            ->orderBy('period_year')
            ->orderBy('period_month')
            ->get()
            ->map(fn ($p) => [
                'period' => $p,
                'deadline' => Carbon::create($p->period_year, $p->period_month, 1)
                    ->addMonth()
                    ->addDays($graceDays)
                    ->startOfDay(),
            ]);
    }

    private static function satuanFor(mixed $mappingId): SatuanPengukur
    {
        if (blank($mappingId)) {
            return SatuanPengukur::Persentase;
        }

        $mapping = IndicatorUnitMapping::with('bookIndicator')->find($mappingId);

        return SatuanPengukur::fromSnapshot($mapping?->bookIndicator?->snapshot_data ?? []);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            // No open period at all
            Callout::make('Tidak ada periode input terbuka')
                ->description(function () {
                    $unitIds = Auth::user()->units->pluck('id');

                    $locked = SubmissionPeriod::whereIn('unit_id', $unitIds)
                        ->effectivelyClosed()
                        ->orderBy('period_year', 'desc')
                        ->orderBy('period_month', 'desc')
                        ->with('unit')
                        ->limit(3)
                        ->get();

                    $lines = ['Semua periode sudah terkunci. Ajukan permintaan buka periode agar admin dapat meninjau.'];

                    foreach ($locked as $p) {
                        $bulan = Carbon::create($p->period_year, $p->period_month, 1)->translatedFormat('F Y');
                        $lines[] = "• {$bulan}, {$p->unit->name} (terkunci)";
                    }

                    return new HtmlString(implode('<br>', $lines));
                })
                ->danger()
                ->controls([
                    Action::make('ajukan_buka')
                        ->label('Ajukan Buka Periode')
                        ->icon('heroicon-o-lock-open')
                        ->url(fn () => RevisionRequestResource::getUrl('create'))
                        ->color('warning'),
                ])
                ->visible(function () {
                    $unitIds = Auth::user()->units->pluck('id');

                    return SubmissionPeriod::whereIn('unit_id', $unitIds)
                        ->effectivelyOpen()
                        ->doesntExist();
                }),

            // Period closing within 2 days
            Callout::make('Periode segera terkunci')
                ->description(function () {
                    $periods = self::getOpenPeriodsWithDeadline();
                    $today = today();
                    $lines = ["Hari ini: {$today->translatedFormat('l, d F Y')}"];

                    foreach ($periods as ['period' => $p, 'deadline' => $deadline]) {
                        $daysLeft = (int) $today->diffInDays($deadline, false);
                        $bulan = Carbon::create($p->period_year, $p->period_month, 1)
                            ->translatedFormat('F Y');
                        $lines[] = "Periode {$bulan} tutup dalam {$daysLeft} hari "
                            ."({$deadline->translatedFormat('d F Y')}).";
                    }

                    return new HtmlString(implode('<br>', $lines));
                })
                ->warning()
                ->visible(function () {
                    $periods = self::getOpenPeriodsWithDeadline();
                    if ($periods->isEmpty()) {
                        return false;
                    }

                    return $periods->contains(
                        fn ($item) => today()->diffInDays($item['deadline'], false) <= 2
                    );
                }),

            // Normal open state
            Callout::make('Periode Input Terbuka')
                ->description(function () {
                    $periods = self::getOpenPeriodsWithDeadline();
                    $today = today();
                    $lines = ["Hari ini: {$today->translatedFormat('l, d F Y')}"];

                    foreach ($periods as ['period' => $p, 'deadline' => $deadline]) {
                        $daysLeft = (int) $today->diffInDays($deadline, false);
                        $bulan = Carbon::create($p->period_year, $p->period_month, 1)
                            ->translatedFormat('F Y');
                        $lines[] = "Periode {$bulan} terbuka, tutup {$daysLeft} hari lagi "
                            ."({$deadline->translatedFormat('d F Y')}).";
                    }

                    return new HtmlString(implode('<br>', $lines));
                })
                ->info()
                ->visible(function () {
                    $periods = self::getOpenPeriodsWithDeadline();
                    if ($periods->isEmpty()) {
                        return false;
                    }

                    return $periods->every(
                        fn ($item) => today()->diffInDays($item['deadline'], false) > 2
                    );
                }),

            Select::make('mapping_id')
                ->label('Indikator')
                ->options(function () {
                    $unitIds = Auth::user()->units->pluck('id');

                    return IndicatorUnitMapping::with('bookIndicator.indicator', 'unit')
                        ->whereIn('unit_id', $unitIds)
                        ->whereHas('bookIndicator.book', fn (Builder $q) => $q->where('status', BookStatus::Active))
                        ->get()
                        ->mapWithKeys(fn ($m) => [
                            $m->id => $m->bookIndicator->indicator->judul_indikator
                                .' ('.$m->unit->code.')',
                        ]);
                })
                ->required()
                ->searchable()
                ->live(),

            DatePicker::make('input_date')
                ->label('Tanggal')
                ->required()
                ->native(false)
                ->maxDate(today())
                ->minDate(function () {
                    $unitIds = Auth::user()->units->pluck('id');

                    $earliest = SubmissionPeriod::whereIn('unit_id', $unitIds)
                        ->effectivelyOpen()
                        ->orderBy('period_year')
                        ->orderBy('period_month')
                        ->first();

                    // No open period → block all dates (minDate > maxDate)
                    if (! $earliest) {
                        return today()->addDay();
                    }

                    return Carbon::create($earliest->period_year, $earliest->period_month, 1);
                })
                ->disabledDates(function () {
                    $unitIds = Auth::user()->units->pluck('id');

                    $openPeriods = SubmissionPeriod::whereIn('unit_id', $unitIds)
                        ->effectivelyOpen()
                        ->get()
                        ->map(fn ($p) => [
                            'year' => $p->period_year,
                            'month' => $p->period_month,
                        ]);

                    if ($openPeriods->isEmpty()) {
                        return [];
                    }

                    // Collect all open (year, month) pairs for fast lookup
                    $openKeys = $openPeriods
                        ->map(fn ($p) => "{$p['year']}-{$p['month']}")
                        ->flip();

                    // Walk from start of earliest open period to today
                    $earliest = $openPeriods->sortBy('year')->sortBy('month')->first();
                    $start = Carbon::create($earliest['year'], $earliest['month'], 1);
                    $end = today();

                    $disabled = [];
                    for ($day = $start->copy(); $day->lte($end); $day->addDay()) {
                        $key = $day->year.'-'.$day->month;
                        if (! isset($openKeys[$key])) {
                            $disabled[] = $day->toDateString();
                        }
                    }

                    return $disabled;
                })
                ->displayFormat('d/m/Y')
                ->helperText('Pilih tanggal dari periode yang terbuka. Tanggal abu-abu berarti periode sudah terkunci.'),

            TextInput::make('numerator_value')
                ->label(fn (Get $get) => self::satuanFor($get('mapping_id'))->numeratorLabel())
                ->numeric()
                ->required()
                ->minValue(0)
                ->live(onBlur: true),

            // Indikator hitungan (jumlah kejadian/hari) tidak punya penyebut;
            // memaksanya terisi akan membuat hasilnya dipersentasekan.
            TextInput::make('denominator_value')
                ->label('Penyebut (D)')
                ->numeric()
                ->required(fn (Get $get) => ! self::satuanFor($get('mapping_id'))->isAbsolute())
                ->visible(fn (Get $get) => ! self::satuanFor($get('mapping_id'))->isAbsolute())
                ->minValue(0)
                ->live(onBlur: true),

            Textarea::make('notes')
                ->label('Catatan')
                ->nullable()
                ->rows(2),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('input_date')
                    ->label('Tanggal')
                    ->date('d/m/Y')
                    ->sortable(),

                TextColumn::make('mapping.bookIndicator.indicator.judul_indikator')
                    ->label('Indikator')
                    ->limit(40)
                    ->searchable()
                    ->toggleable(),

                TextColumn::make('numerator_value')
                    ->label('N')
                    ->numeric()
                    ->toggleable(),

                TextColumn::make('denominator_value')
                    ->label('D')
                    ->numeric()
                    ->placeholder('-')
                    ->toggleable(),

                TextColumn::make('result')
                    ->label('Capaian')
                    ->state(fn (DailyInput $r): string => $r->satuan()->format($r->result))
                    ->toggleable(),

                TextColumn::make('enteredBy.name')
                    ->label('Diinput oleh')
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('input_date', 'desc');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListDailyInputs::route('/'),
            'create' => Pages\CreateDailyInput::route('/create'),
        ];
    }
}
