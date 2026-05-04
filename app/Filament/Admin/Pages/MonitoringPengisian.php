<?php

namespace App\Filament\Admin\Pages;

use App\Enums\WaEventType;
use App\Models\DailyInput;
use App\Models\IndicatorUnitMapping;
use App\Models\Scopes\MappingUnitScope;
use App\Models\Scopes\UnitScope;
use App\Models\Setting;
use App\Models\Unit;
use App\Models\WaTemplate;
use App\Services\WaNotificationService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\HtmlString;

class MonitoringPengisian extends Page
{
    public static function canAccess(): bool
    {
        return auth()->user()?->hasRole('admin') ?? false;
    }

    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-clipboard-document-check';
    protected static ?string $navigationLabel = 'Monitoring Pengisian';
    protected static \UnitEnum|string|null $navigationGroup = 'Pengisian Data';
    protected static ?int $navigationSort = 1;
    protected static ?string $title = 'Monitoring Pengisian Data';
    protected static ?string $slug = 'monitoring-pengisian';
    protected string $view = 'filament.admin.pages.monitoring-pengisian';

    protected function getHeaderActions(): array
    {
        return [
            Action::make('sendWaReminder')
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
                    $today     = today();
                    $graceDays = (int) Setting::where('key', 'grace_period_days')->value('value') ?: 5;
                    $prevMonth = $today->copy()->subMonth();
                    $deadline  = $today->copy()->startOfMonth()->addDays($graceDays - 1)->translatedFormat('d F Y');
                    $isGrace   = $today->day <= $graceDays;

                    // Pre-select incomplete units — batch query, no UnitScope
                    $incompleteIds = [];
                    if ($isGrace) {
                        $units = Unit::where('is_active', true)->get(['id']);

                        $mappingsByUnit = IndicatorUnitMapping::withoutGlobalScope(UnitScope::class)
                            ->whereIn('unit_id', $units->pluck('id'))
                            ->select(['id', 'unit_id'])
                            ->get()
                            ->groupBy('unit_id');

                        $allMappingIds = $mappingsByUnit->flatten()->pluck('id');

                        $filledDatesByMapping = DailyInput::withoutGlobalScope(MappingUnitScope::class)
                            ->whereIn('mapping_id', $allMappingIds)
                            ->whereYear('input_date', $prevMonth->year)
                            ->whereMonth('input_date', $prevMonth->month)
                            ->select(['mapping_id', 'input_date'])
                            ->get()
                            ->groupBy(fn ($i) => \Carbon\Carbon::parse($i->input_date)->format('Y-m-d'));

                        $incompleteIds = $units->filter(function (Unit $unit) use ($mappingsByUnit, $filledDatesByMapping, $prevMonth) {
                            $unitMappingIds = $mappingsByUnit->get($unit->id, collect())->pluck('id');
                            if ($unitMappingIds->isEmpty()) return false;

                            $total = $unitMappingIds->count();
                            $filledDays = $filledDatesByMapping->filter(
                                fn ($dateInputs) => $dateInputs->whereIn('mapping_id', $unitMappingIds)->unique('mapping_id')->count() >= $total
                            )->count();

                            return $filledDays < $prevMonth->daysInMonth;
                        })->pluck('id')->toArray();
                    }

                    $incompleteCount = count($incompleteIds);

                    // Context info
                    $contextHtml = $isGrace
                        ? '<div class="rounded-lg bg-amber-50 border border-amber-200 px-4 py-3 text-sm text-amber-800 space-y-1">
                            <p class="font-semibold">⏳ Grace period ' . $prevMonth->translatedFormat('F Y') . ' aktif — deadline ' . $deadline . '</p>
                            <p>' . ($incompleteCount > 0
                                ? $incompleteCount . ' unit belum melengkapi data bulan lalu dan sudah dipilih secara otomatis. Unit yang sudah lengkap tidak dipilih.'
                                : 'Semua unit sudah melengkapi data bulan lalu. Kamu tetap bisa pilih unit secara manual jika diperlukan.') . '</p>
                           </div>'
                        : '<div class="rounded-lg bg-blue-50 border border-blue-200 px-4 py-3 text-sm text-blue-800">
                            <p>Tidak dalam grace period. Pilih unit secara manual untuk kirim reminder.</p>
                           </div>';

                    // Message preview
                    $template = WaTemplate::where('event_type', WaEventType::ManualReminder->value)
                        ->where('is_active', true)
                        ->first();

                    $createTemplateUrl = \App\Filament\Admin\Resources\WaTemplateResource::getUrl('create');

                    $previewHtml = $template
                        ? '<div class="space-y-1">
                            <p class="text-xs font-semibold text-gray-500 uppercase tracking-wide">Template: ' . e($template->name) . '</p>
                            <div class="rounded-lg bg-gray-50 border border-gray-200 px-4 py-3 text-sm text-gray-700 whitespace-pre-wrap font-mono leading-relaxed">'
                                . e($template->body) .
                            '</div>
                            <p class="text-xs text-gray-400">Variabel <code class="bg-gray-100 px-1 rounded">{...}</code> akan diganti otomatis saat pengiriman.</p>
                           </div>'
                        : '<div class="rounded-lg bg-red-50 border border-red-200 px-4 py-3 text-sm text-red-700 space-y-3">
                            <div>
                                <p class="font-semibold">Template WA belum dikonfigurasi</p>
                                <p class="mt-1 text-red-600">Buat template dengan event <em>Manual Reminder</em> sebelum bisa mengirim.</p>
                            </div>
                            <a href="' . e($createTemplateUrl) . '" target="_blank"
                               class="inline-flex items-center gap-1.5 rounded-lg bg-red-600 hover:bg-red-700 px-3 py-1.5 text-xs font-semibold text-white transition">
                                Buat Template Sekarang →
                            </a>
                           </div>';

                    return [
                        Placeholder::make('context')
                            ->label('')
                            ->content(new HtmlString($contextHtml)),

                        Select::make('unit_ids')
                            ->label('Pilih Unit Penerima')
                            ->multiple()
                            ->searchable()
                            ->options(function () use ($incompleteIds) {
                                $incomplete = Unit::whereIn('id', $incompleteIds)->orderBy('name')->pluck('name', 'id');
                                $complete   = Unit::where('is_active', true)->whereNotIn('id', $incompleteIds)->orderBy('name')->pluck('name', 'id');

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

                        Placeholder::make('preview')
                            ->label('Preview Pesan WA')
                            ->content(new HtmlString($previewHtml)),

                        Checkbox::make('confirmed')
                            ->label('Saya konfirmasi pengiriman WA ke semua unit yang dipilih di atas')
                            ->required()
                            ->accepted()
                            ->validationMessages(['accepted' => 'Centang konfirmasi sebelum mengirim.'])
                            ->visible((bool) $template),
                    ];
                })
                ->action(function (array $data) {
                    $units     = Unit::with('picUser')->whereIn('id', $data['unit_ids'])->get();
                    $service   = app(WaNotificationService::class);
                    $today     = today();
                    $graceDays = (int) Setting::where('key', 'grace_period_days')->value('value') ?: 5;
                    $prevMonth = $today->copy()->subMonth();
                    $deadline  = $today->copy()->startOfMonth()->addDays($graceDays - 1)->translatedFormat('d F Y');
                    $monthYear = $prevMonth->translatedFormat('F Y');

                    foreach ($units as $unit) {
                        $mappingIds = IndicatorUnitMapping::withoutGlobalScope(UnitScope::class)
                            ->where('unit_id', $unit->id)
                            ->pluck('id');

                        $filledDays = $mappingIds->isNotEmpty()
                            ? DailyInput::withoutGlobalScope(MappingUnitScope::class)
                                ->whereIn('mapping_id', $mappingIds)
                                ->whereYear('input_date', $prevMonth->year)
                                ->whereMonth('input_date', $prevMonth->month)
                                ->select('input_date')
                                ->groupBy('input_date')
                                ->havingRaw('COUNT(DISTINCT mapping_id) >= ?', [$mappingIds->count()])
                                ->count()
                            : 0;

                        $service->dispatchForUnit(
                            WaEventType::ManualReminder,
                            $unit,
                            [
                                'unit_name'        => $unit->name,
                                'pic_name'         => $unit->picUser?->name ?? '-',
                                'month_year'       => $monthYear,
                                'deadline'         => $deadline,
                                'incomplete_count' => $prevMonth->daysInMonth - $filledDays,
                            ]
                        );
                    }

                    Notification::make()
                        ->title('Reminder WA dikirim ke ' . $units->count() . ' unit')
                        ->success()
                        ->send();
                }),
        ];
    }
}
