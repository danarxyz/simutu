<?php

namespace App\Filament\Unit\Resources;

use App\Enums\RecordStatus;
use App\Enums\SatuanPengukur;
use App\Enums\TargetType;
use App\Filament\Unit\Resources\AtlRecordResource\Pages;
use App\Models\AtlRecord;
use App\Models\User;
use App\Services\LaporanService;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Textarea;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class AtlRecordResource extends Resource
{
    protected static ?string $model = AtlRecord::class;

    protected static \BackedEnum|string|null $navigationIcon = 'heroicon-o-exclamation-triangle';

    protected static ?string $modelLabel = 'Catatan Analisa';

    protected static ?string $pluralModelLabel = 'Tugas Analisa';

    protected static ?string $navigationLabel = 'Tugas Analisa';

    protected static \UnitEnum|string|null $navigationGroup = 'Ruang Kerja Mutu';

    protected static ?int $navigationSort = 31;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canViewAny(): bool
    {
        $user = Auth::user();

        return $user instanceof User && $user->hasRole('penanggungjawab_unit');
    }

    public static function canEdit(Model $record): bool
    {
        $user = Auth::user();

        return $user instanceof User
            && $user->hasRole('penanggungjawab_unit')
            && in_array($record->status, [RecordStatus::Pending, RecordStatus::Returned]);
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        $unitIds = Auth::user()->units->pluck('id');

        return parent::getEloquentQuery()
            ->whereHas('mapping', fn (Builder $q) => $q->whereIn('unit_id', $unitIds))
            ->with(['mapping.bookIndicator.indicator', 'submittedBy']);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Hidden::make('status')->dehydrated(false),
            Hidden::make('admin_note')->dehydrated(false),
            Section::make('Ada masukan dari admin')
                ->description(fn (Get $get) => $get('admin_note') ?: 'Admin mengembalikan analisa ini. Silakan perbaiki sebelum menyimpan kembali.')
                ->icon('heroicon-m-exclamation-circle')
                ->visible(fn (Get $get) => $get('status') === RecordStatus::Returned)
                ->schema([]),
            Textarea::make('root_cause')
                ->label('Menurut kamu, apa yang menyebabkan ini?')
                ->required()
                ->rows(4),
            Textarea::make('action_plan')
                ->label('Langkah perbaikannya?')
                ->required()
                ->rows(4),
            View::make('filament.schemas.atl-submit-warning'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('mapping.bookIndicator.indicator.judul_indikator')
                    ->label('Indikator')
                    ->limit(45)
                    ->searchable(),
                TextColumn::make('period_label')
                    ->label('Periode')
                    ->state(fn (AtlRecord $r): string => sprintf('%02d/%04d', $r->period_month, $r->period_year)),
                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->color(fn ($state) => match ($state?->value ?? $state) {
                        'pending' => 'warning',
                        'submitted' => 'info',
                        'reviewed' => 'success',
                        'returned' => 'danger',
                        default => 'gray',
                    })
                    ->formatStateUsing(fn ($state) => match ($state?->value ?? $state) {
                        'pending' => 'Belum diisi',
                        'submitted' => 'Menunggu tinjauan',
                        'reviewed' => 'Diverifikasi',
                        'returned' => 'Ada masukan',
                        default => $state,
                    }),
                TextColumn::make('submitted_at')
                    ->label('Diisi pada')
                    ->dateTime('d/m/Y H:i')
                    ->placeholder('—'),
            ])
            ->filters([
                SelectFilter::make('period_year')
                    ->label('Tahun')
                    ->indicator('Tahun')
                    ->options(fn () => AtlRecord::withoutGlobalScopes()
                        ->whereHas('mapping', fn ($q) => $q->whereIn('unit_id', Auth::user()->units->pluck('id')))
                        ->distinct()
                        ->orderByDesc('period_year')
                        ->pluck('period_year', 'period_year')
                        ->toArray()
                    )
                    ->default((string) now()->subMonth()->year),
                SelectFilter::make('period_month')
                    ->label('Bulan')
                    ->indicator('Bulan')
                    ->options(collect(range(1, 12))->mapWithKeys(fn ($m) => [$m => Carbon::create(2000, $m, 1)->locale('id')->translatedFormat('F')])->all())
                    ->default((string) now()->subMonth()->month),
                SelectFilter::make('status')
                    ->label('Status')
                    ->indicator('Status')
                    ->options([
                        'pending' => 'Belum diisi',
                        'submitted' => 'Menunggu tinjauan',
                        'reviewed' => 'Diverifikasi',
                        'returned' => 'Ada masukan',
                    ]),
            ])
            ->filtersTriggerAction(
                fn (Action $action) => $action
                    ->button()
                    ->label('Filter Periode')
                    ->icon('heroicon-m-funnel')
            )
            ->headerActions([
                Action::make('resetFilters')
                    ->label('Hapus Semua Filter')
                    ->icon('heroicon-m-x-mark')
                    ->color('gray')
                    ->action(fn ($livewire) => $livewire->resetTableFilters()),
            ])
            ->emptyStateHeading('Tidak ada tugas analisa')
            ->emptyStateDescription('Tugas analisa akan muncul otomatis saat indikator tidak tercapai pada bulan berjalan.')
            ->emptyStateIcon('heroicon-o-exclamation-triangle')
            ->recordActions([
                EditAction::make()
                    ->authorize(fn (AtlRecord $r): bool => static::canEdit($r))
                    ->label(fn (AtlRecord $r) => $r->status === RecordStatus::Returned ? 'Perbaiki' : 'Isi')
                    ->icon(fn (AtlRecord $r) => $r->status === RecordStatus::Returned ? 'heroicon-m-exclamation-circle' : 'heroicon-m-pencil-square')
                    ->color(fn (AtlRecord $r) => $r->status === RecordStatus::Returned ? 'warning' : 'primary')
                    ->modalHeading(fn (AtlRecord $r) => $r->status === RecordStatus::Returned
                        ? 'Perbaiki analisa, ada masukan dari admin'
                        : 'Isi analisa bulan ini')
                    ->visible(fn (AtlRecord $r) => in_array($r->status, [RecordStatus::Pending, RecordStatus::Returned]))
                    ->before(function (AtlRecord $record, array $data, Action $action) {
                        if (
                            $record->status === RecordStatus::Returned &&
                            $data['root_cause'] === $record->root_cause &&
                            $data['action_plan'] === $record->action_plan
                        ) {
                            Notification::make()
                                ->title('Belum ada perubahan')
                                ->body('Perbaiki analisa sesuai catatan admin sebelum menyimpan ulang.')
                                ->duration(5000)->warning()
                                ->send();
                            $action->halt();
                        }
                    })
                    ->using(function (Model $record, array $data): Model {
                        $data['status'] = RecordStatus::Submitted;
                        $data['submitted_by'] = Auth::id();
                        $data['submitted_at'] = now();
                        $record->update($data);

                        $admins = User::role('admin')->get();
                        Notification::make()
                            ->title('ATL baru menunggu tinjauan')
                            ->body("Unit {$record->mapping->unit?->name}, {$record->period_month}/{$record->period_year}.")
                            ->actions([
                                Action::make('lihat')
                                    ->label('Buka ATL')
                                    ->url(url('/admin/resources/atl-records/'.$record->id)),
                            ])
                            ->sendToDatabase($admins);

                        return $record;
                    }),
                ViewAction::make(),
            ])
            ->toolbarActions([])
            ->defaultSort('created_at', 'desc');
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Informasi Analisa')
                ->description(fn (AtlRecord $r) => match ($r->status) {
                    'submitted' => 'Analisa sedang dalam proses tinjauan admin. Kamu akan diberitahu jika ada keputusan.',
                    'reviewed' => 'Admin telah memverifikasi analisa ini. Tidak diperlukan tindakan lebih lanjut.',
                    'returned' => 'Admin mengembalikan analisa ini karena ada yang perlu diperbaiki. Buka halaman Laporan Unit untuk memperbaikinya.',
                    default => 'Analisa untuk indikator ini belum diisi.',
                })
                ->schema([
                    TextEntry::make('mapping.bookIndicator.indicator.judul_indikator')->label('Indikator'),
                    TextEntry::make('period_label')
                        ->label('Periode')
                        ->state(fn (AtlRecord $r) => Carbon::createFromDate($r->period_year, $r->period_month, 1)->locale('id')->isoFormat('MMMM YYYY')),
                    TextEntry::make('status')
                        ->label('Status')
                        ->icon(fn ($state) => match ($state?->value ?? $state) {
                            'pending' => 'heroicon-m-clock',
                            'submitted' => 'heroicon-m-paper-airplane',
                            'reviewed' => 'heroicon-m-shield-check',
                            'returned' => 'heroicon-m-exclamation-circle',
                            default => null,
                        })
                        ->iconColor(fn ($state) => match ($state?->value ?? $state) {
                            'pending' => 'warning',
                            'submitted' => 'info',
                            'reviewed' => 'success',
                            'returned' => 'danger',
                            default => 'gray',
                        })
                        ->color(fn ($state) => match ($state?->value ?? $state) {
                            'pending' => 'warning',
                            'submitted' => 'info',
                            'reviewed' => 'success',
                            'returned' => 'danger',
                            default => 'gray',
                        })
                        ->formatStateUsing(fn ($state) => match ($state?->value ?? $state) {
                            'pending' => 'Belum diisi',
                            'submitted' => 'Menunggu tinjauan',
                            'reviewed' => 'Diverifikasi',
                            'returned' => 'Ada masukan',
                            default => $state,
                        }),
                ])->columns(3),
            Section::make('Konteks Capaian')
                ->description('Capaian indikator pada bulan yang dianalisa')
                ->schema([
                    TextEntry::make('target')
                        ->label('Target')
                        ->state(function (AtlRecord $r): string {
                            $snapshot = $r->mapping?->bookIndicator?->snapshot_data ?? [];
                            $target = $snapshot['target_pencapaian'] ?? null;
                            $type = $snapshot['target_type'] ?? 'maximize';
                            if ($target === null) {
                                return '—';
                            }

                            return SatuanPengukur::Persentase->targetLabel((float) $target, TargetType::tryFrom((string) $type) ?? TargetType::Maximize);
                        }),
                    TextEntry::make('capaian')
                        ->label('Capaian')
                        ->state(function (AtlRecord $r): string {
                            $capaian = app(LaporanService::class)
                                ->getCapaianBulanan($r->mapping_id, $r->period_year, $r->period_month);
                            $persen = $capaian['capaian_persen'];

                            return $persen !== null ? "{$persen}%" : '—';
                        }),
                    TextEntry::make('capaian_status')
                        ->label('Hasil')
                        ->state(fn (): string => 'Tidak Tercapai')
                        ->badge()
                        ->color('danger'),
                ])->columns(3),
            Section::make('Catatan dari Admin')
                ->icon('heroicon-m-exclamation-circle')
                ->iconColor('warning')
                ->visible(fn (AtlRecord $r) => $r->status === RecordStatus::Returned && $r->admin_note)
                ->schema([
                    TextEntry::make('admin_note')->hiddenLabel()->columnSpanFull(),
                ]),
            Section::make('Analisa Penyebab')
                ->schema([
                    TextEntry::make('root_cause')->hiddenLabel()->columnSpanFull()->placeholder('Belum diisi.'),
                ]),
            Section::make('Rencana Tindak Lanjut')
                ->schema([
                    TextEntry::make('action_plan')->hiddenLabel()->columnSpanFull()->placeholder('Belum diisi.'),
                ]),
        ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListAtlRecords::route('/'),
        ];
    }
}
