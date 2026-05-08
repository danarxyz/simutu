<?php

namespace App\Filament\Unit\Pages;

use App\Models\IndicatorUnitMapping;
use App\Models\Scopes\UnitScope;
use App\Models\Unit;
use BackedEnum;
use Filament\Forms\Components\Select;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;

class FiguraMutu extends Page implements HasForms
{
    use InteractsWithForms;
    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-document-text';
    protected static ?string $navigationLabel = 'Figura Mutu';
    protected static ?string $title = 'Figura Mutu';
    protected static ?string $slug = 'figura-mutu';
    protected static \UnitEnum|string|null $navigationGroup = 'Pelaporan & Dokumen';
    protected static ?int $navigationSort = 30;
    protected string $view = 'filament.unit.pages.figura-mutu';

    public static function canAccess(): bool
    {
        return Auth::user()?->hasRole('unit_manager') ?? false;
    }

    #[Url(as: 'unit', except: '')]
    public ?int $selectedUnitId = null;

    public ?array $data = [];

    public function mount(): void
    {
        $units = Auth::user()->units->sortBy('name');
        if (! $this->selectedUnitId && $units->isNotEmpty()) {
            $this->selectedUnitId = $units->first()->id;
        }
        $this->form->fill(['unit_id' => $this->selectedUnitId]);
    }

    public function form(\Filament\Schemas\Schema $schema): \Filament\Schemas\Schema
    {
        $options = Auth::user()->units->sortBy('name')->pluck('name', 'id');

        return $schema->statePath('data')->components([
            Select::make('unit_id')
                ->label('Unit Kerja')
                ->options($options)
                ->visible($options->count() > 1)
                ->live()
                ->afterStateUpdated(function (?int $state) {
                    if ($state) {
                        $this->selectedUnitId = $state;
                        unset($this->indicatorRows);
                    }
                }),
        ]);
    }

    #[Computed]
    public function selectedUnit(): ?Unit
    {
        return $this->selectedUnitId ? Unit::find($this->selectedUnitId) : null;
    }

    #[Computed]
    public function indicatorRows(): array
    {
        if (! $this->selectedUnitId) return [];

        $year = now()->year;

        $mappings = IndicatorUnitMapping::withoutGlobalScope(UnitScope::class)
            ->where('unit_id', $this->selectedUnitId)
            ->whereHas('bookIndicator.book', fn ($q) => $q->where('year', $year))
            ->with(['bookIndicator.indicator'])
            ->get();

        $layerMap = [
            'nasional'      => ['label' => 'INM',       'slug' => 'nasional'],
            'prioritas_rs'  => ['label' => 'IMP-RS',    'slug' => 'prioritas-rs'],
            'prioritas_unit'=> ['label' => 'IMP-Unit',  'slug' => 'prioritas-unit'],
            'unit'          => ['label' => 'IM-Unit',   'slug' => 'unit'],
        ];

        return $mappings->map(function ($mapping) use ($layerMap) {
            $indicator = $mapping->bookIndicator->indicator;
            $snapshot  = $mapping->bookIndicator->snapshot_data ?? [];
            $target    = isset($snapshot['target_pencapaian'])
                ? (float) $snapshot['target_pencapaian']
                : ($indicator->target_pencapaian !== null ? (float) $indicator->target_pencapaian : null);
            $targetType = $snapshot['target_type'] ?? $indicator->target_type ?? 'maximize';
            $layer = $indicator->layer ?? 'unit';
            $layerInfo = $layerMap[$layer] ?? ['label' => $layer, 'slug' => 'unit'];

            return [
                'judul'       => $indicator->judul_indikator,
                'kategori'    => $layerInfo['label'],
                'layer_slug'  => $layerInfo['slug'],
                'target'      => $target,
                'target_type' => $targetType,
            ];
        })->sortBy(fn ($r) => array_search($r['layer_slug'], ['nasional', 'prioritas-rs', 'prioritas-unit', 'unit']))->values()->all();
    }

    protected function getHeaderActions(): array
    {
        return [];
    }
}
