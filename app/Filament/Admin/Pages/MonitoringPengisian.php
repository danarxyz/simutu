<?php

namespace App\Filament\Admin\Pages;

use App\Enums\SettingKey;
use App\Enums\WaEventType;
use App\Filament\Admin\Resources\WaTemplateResource;
use App\Models\DailyInput;
use App\Models\IndicatorUnitMapping;
use App\Models\Scopes\MappingUnitScope;
use App\Models\Scopes\UnitScope;
use App\Models\Setting;
use App\Models\Unit;
use App\Models\WaTemplate;
use App\Services\WaNotificationService;
use BackedEnum;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View;

class MonitoringPengisian extends Page
{
    public static function canAccess(): bool
    {
        return auth()->user()?->hasRole('admin') ?? false;
    }

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-clipboard-document-check';

    protected static ?string $navigationLabel = 'Monitoring Pengisian';

    protected static \UnitEnum|string|null $navigationGroup = 'Pengisian Data';

    protected static ?int $navigationSort = 1;

    protected static ?string $title = 'Monitoring Pengisian Data';

    protected static ?string $slug = 'monitoring-pengisian';

    protected string $view = 'filament.admin.pages.monitoring-pengisian';

    /** Diperiksa di setiap request, termasuk dari tab lama setelah role diturunkan. */
    public function boot(): void
    {
        abort_unless(static::canAccess(), 403);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('sendWaReminder')
                ->authorize(fn (): bool => static::canAccess())
                ->label('Kirim WA Reminder')
                ->icon('heroicon-o-chat-bubble-left-ellipsis')
                ->color('success')
                ->modalHeading('Kirim Reminder WA ke Unit')
                ->modalSubmitActionLabel('Kirim Sekarang')
                ->modalSubmitAction(fn ($action) => $action->hidden(
                    ! WaTemplate::where('event_type', WaEventType::ManualReminder->value)
                        ->where('is_active', true)
                        ->exists()
                ))
                ->modalWidth('lg')
                ->form(function () {
                    $defaultMonth = today()->subMonth()->format('Y-m');

                    $template = WaTemplate::where('event_type', WaEventType::ManualReminder->value)
                        ->where('is_active', true)
                        ->first();
                    $createTemplateUrl = WaTemplateResource::getUrl('create');

                    $previewHtml = $template
                        ? '<div class="space-y-2">
                            <div class="flex items-center justify-between">
                                <p class="text-xs font-semibold text-gray-500 uppercase tracking-wide">Template: '.e($template->name).'</p>
                                <a href="'.e(WaTemplateResource::getUrl('edit', ['record' => $template->id])).'" target="_blank"
                                   class="inline-flex items-center gap-1 text-xs text-primary-600 hover:text-primary-800 font-medium">
                                    <svg aria-hidden="true" class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="m16.862 4.487 1.687-1.688a1.875 1.875 0 1 1 2.652 2.652L10.582 16.07a4.5 4.5 0 0 1-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 0 1 1.13-1.897l8.932-8.931Z" />
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 7.125 16.875 4.5" />
                                    </svg>
                                    Edit Template
                                </a>
                            </div>
                            <div class="rounded-lg bg-gray-50 border border-gray-200 px-4 py-3 text-sm text-gray-700 whitespace-pre-wrap font-mono leading-relaxed">'
                                .e($template->body).
                            '</div>
                            <p class="text-xs text-gray-400">Variabel <code class="bg-gray-100 px-1 rounded">{...}</code> akan diganti otomatis saat pengiriman.</p>
                           </div>'
                        : '<div class="rounded-lg bg-red-50 border border-red-200 px-4 py-3 text-sm text-red-700 space-y-3">
                            <div>
                                <p class="font-semibold">Template WA belum dikonfigurasi</p>
                                <p class="mt-1 text-red-600">Buat template dengan event <em>Manual Reminder</em> sebelum bisa mengirim.</p>
                            </div>
                            <a href="'.e($createTemplateUrl).'" target="_blank"
                               class="inline-flex items-center gap-1.5 rounded-lg bg-red-600 hover:bg-red-700 px-3 py-1.5 text-xs font-semibold text-white transition">
                                Buat Template Sekarang →
                            </a>
                           </div>';

                    return [
                        Select::make('target_month')
                            ->label('Bulan Target')
                            ->options(function () {
                                $options = [];
                                for ($i = 0; $i <= 12; $i++) {
                                    $m = today()->subMonths($i)->startOfMonth();
                                    $options[$m->format('Y-m')] = $m->translatedFormat('F Y');
                                }

                                return $options;
                            })
                            ->default($defaultMonth)
                            ->required()
                            ->live()
                            ->afterStateUpdated(fn ($state, $set) => $set(
                                'unit_ids',
                                $this->computeIncompleteIds($state ?? today()->subMonth()->format('Y-m'))
                            )),

                        Select::make('unit_ids')
                            ->label('Pilih Unit Penerima')
                            ->multiple()
                            ->searchable()
                            ->default(fn () => $this->computeIncompleteIds($defaultMonth))
                            ->options(function (Get $get) {
                                $yearMonth = $get('target_month') ?? today()->subMonth()->format('Y-m');
                                $incompleteIds = $this->computeIncompleteIds($yearMonth);

                                $incomplete = Unit::whereIn('id', $incompleteIds)->orderBy('name')->pluck('name', 'id');
                                $complete = Unit::where('is_active', true)->whereNotIn('id', $incompleteIds)->orderBy('name')->pluck('name', 'id');

                                $options = [];
                                if ($incomplete->isNotEmpty()) {
                                    $options['Belum Lengkap'] = $incomplete->toArray();
                                }
                                if ($complete->isNotEmpty()) {
                                    $options['Sudah Lengkap'] = $complete->toArray();
                                }

                                return $options;
                            })
                            ->helperText('Unit belum lengkap ditampilkan di atas. Unit sudah lengkap tetap bisa dipilih jika perlu.')
                            ->required()
                            ->visible((bool) $template),

                        View::make('filament.schemas.wa-reminder-preview')
                            ->viewData(['html' => $previewHtml]),

                        Checkbox::make('confirmed')
                            ->label('Saya konfirmasi pengiriman WA ke semua unit yang dipilih di atas')
                            ->required()
                            ->accepted()
                            ->validationMessages(['accepted' => 'Centang konfirmasi sebelum mengirim.'])
                            ->visible((bool) $template),
                    ];
                })
                ->action(function (array $data) {
                    $units = Unit::with('picUser')->whereIn('id', $data['unit_ids'])->get();
                    $service = app(WaNotificationService::class);
                    $today = today();
                    $graceDays = Setting::get(SettingKey::GracePeriodDays);

                    $targetMonth = Carbon::createFromFormat('Y-m', $data['target_month'])->startOfMonth();
                    $deadline = $today->copy()->startOfMonth()->addDays($graceDays - 1)->translatedFormat('d F Y');
                    $monthYear = $targetMonth->translatedFormat('F Y');

                    $allLogs = [];

                    foreach ($units as $unit) {
                        $mappingIds = IndicatorUnitMapping::withoutGlobalScope(UnitScope::class)
                            ->where('unit_id', $unit->id)
                            ->whereHas('bookIndicator.book', fn ($q) => $q->where('year', $targetMonth->year))
                            ->pluck('id');

                        $filledDays = $mappingIds->isNotEmpty()
                            ? DailyInput::withoutGlobalScope(MappingUnitScope::class)
                                ->whereIn('mapping_id', $mappingIds)
                                ->where('input_date', '>=', $targetMonth->copy()->startOfMonth())
                                ->where('input_date', '<', $targetMonth->copy()->addMonth()->startOfMonth())
                                ->select('input_date')
                                ->groupBy('input_date')
                                ->havingRaw('COUNT(DISTINCT mapping_id) >= ?', [$mappingIds->count()])
                                ->count()
                            : 0;

                        $logs = $service->dispatchForUnit(
                            WaEventType::ManualReminder,
                            $unit,
                            [
                                'unit_name' => $unit->name,
                                'pic_name' => $unit->picUser?->name ?? '-',
                                'month_year' => $monthYear,
                                'deadline' => $deadline,
                                'incomplete_count' => $targetMonth->daysInMonth - $filledDays,
                            ]
                        );
                        array_push($allLogs, ...$logs);
                    }

                    $outcome = $service->describeBatchOutcome($allLogs);

                    Notification::make()
                        ->title($outcome['title'])
                        ->duration(3000)->status($outcome['color'])
                        ->send();
                }),
        ];
    }

    private function computeIncompleteIds(string $yearMonth): array
    {
        [$year, $mon] = explode('-', $yearMonth);
        $targetMonth = Carbon::createFromDate($year, $mon, 1);

        $units = Unit::where('is_active', true)->get(['id']);
        $mappingsByUnit = IndicatorUnitMapping::withoutGlobalScope(UnitScope::class)
            ->whereIn('unit_id', $units->pluck('id'))
            ->whereHas('bookIndicator.book', fn ($q) => $q->where('year', $year))
            ->select(['id', 'unit_id'])
            ->get()
            ->groupBy('unit_id');

        $allMappingIds = $mappingsByUnit->flatten()->pluck('id');
        $filledDatesByMapping = DailyInput::withoutGlobalScope(MappingUnitScope::class)
            ->whereIn('mapping_id', $allMappingIds)
            ->where('input_date', '>=', Carbon::create($year, $mon, 1)->startOfMonth())
            ->where('input_date', '<', Carbon::create($year, $mon, 1)->addMonth()->startOfMonth())
            ->select(['mapping_id', 'input_date'])
            ->get()
            ->groupBy(fn ($i) => Carbon::parse($i->input_date)->format('Y-m-d'));

        return $units->filter(function (Unit $unit) use ($mappingsByUnit, $filledDatesByMapping, $targetMonth) {
            $unitMappingIds = $mappingsByUnit->get($unit->id, collect())->pluck('id');
            if ($unitMappingIds->isEmpty()) {
                return false;
            }

            $total = $unitMappingIds->count();
            $filledDays = $filledDatesByMapping->filter(
                fn ($dateInputs) => $dateInputs->whereIn('mapping_id', $unitMappingIds)
                    ->unique('mapping_id')->count() >= $total
            )->count();

            return $filledDays < $targetMonth->daysInMonth;
        })->pluck('id')->toArray();
    }
}
