<?php

namespace App\Filament\Unit\Resources;

use App\Enums\RevisionStatus;
use App\Filament\Unit\Resources\RevisionRequestResource\Pages;
use App\Models\RevisionRequest;
use App\Models\SubmissionPeriod;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\HtmlString;

class RevisionRequestResource extends Resource
{
    protected static ?string $model = RevisionRequest::class;

    protected static \BackedEnum|string|null $navigationIcon = 'heroicon-o-lock-open';

    protected static ?string $modelLabel = 'Pengajuan Buka Periode';

    protected static ?string $pluralModelLabel = 'Pengajuan Buka Periode';

    protected static \UnitEnum|string|null $navigationGroup = 'Ruang Kerja Mutu';

    protected static ?int $navigationSort = 33;

    public static function getEloquentQuery(): Builder
    {
        $unitIds = Auth::user()->units->pluck('id');

        return parent::getEloquentQuery()
            ->whereHas('submissionPeriod', fn ($q) => $q->whereIn('unit_id', $unitIds));
    }

    public static function form(Schema $schema): Schema
    {
        $allLockedCoveredByPending = function (Get $get) {
            $unitId = $get('unit_id');
            $unitIds = $unitId ? [$unitId] : Auth::user()->units->pluck('id')->toArray();
            $pendingPeriodIds = RevisionRequest::where('status', RevisionStatus::Pending)
                ->pluck('submission_period_id');
            $lockedCount = SubmissionPeriod::whereIn('unit_id', $unitIds)
                ->effectivelyClosed()
                ->whereNotIn('id', $pendingPeriodIds)
                ->count();

            return $lockedCount === 0;
        };

        return $schema->components([
            Callout::make('Semua periode terkunci sudah memiliki pengajuan pending yang menunggu persetujuan admin.')
                ->warning()
                ->visible($allLockedCoveredByPending),

            Select::make('unit_id')
                ->label('Unit')
                ->options(fn () => Auth::user()->units->pluck('name', 'id'))
                ->required()
                ->live()
                ->dehydrated(false),

            Select::make('submission_period_id')
                ->label('Periode yang Ingin Dibuka')
                ->options(function (Get $get) {
                    $unitId = $get('unit_id');
                    $pendingPeriodIds = RevisionRequest::where('status', RevisionStatus::Pending)
                        ->pluck('submission_period_id');

                    $query = SubmissionPeriod::where('is_open', false)
                        ->whereNotIn('id', $pendingPeriodIds);

                    if ($unitId) {
                        $query->where('unit_id', $unitId);
                    } else {
                        $query->whereIn('unit_id', Auth::user()->units->pluck('id'));
                    }

                    return $query->get()->mapWithKeys(fn ($p) => [
                        $p->id => Carbon::create($p->period_year, $p->period_month, 1)->translatedFormat('F Y'),
                    ]);
                })
                ->getOptionLabelUsing(function ($value) {
                    $p = SubmissionPeriod::find($value);

                    return $p
                        ? Carbon::create($p->period_year, $p->period_month, 1)->translatedFormat('F Y')
                        : $value;
                })
                ->required()
                ->searchable()
                ->helperText('Pilih unit untuk memfilter periode. Hanya periode terkunci yang ditampilkan.'),

            Textarea::make('reason')
                ->label('Alasan Pengajuan')
                ->required()
                ->minLength(10)
                ->rows(4)
                ->placeholder('Jelaskan mengapa periode ini perlu dibuka kembali...'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('submissionPeriod.unit.name')
                    ->label('Unit')
                    ->searchable()
                    ->toggleable(),

                TextColumn::make('submissionPeriod.period_month')
                    ->label('Bulan/Tahun')
                    ->formatStateUsing(fn ($record) => Carbon::create($record->submissionPeriod->period_year, $record->submissionPeriod->period_month, 1)
                        ->translatedFormat('F Y')
                    ),

                TextColumn::make('user.name')
                    ->label('Diajukan Oleh')
                    ->toggleable(),

                TextColumn::make('reason')
                    ->label('Alasan')
                    ->limit(50)
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->color(fn ($state): string => match ($state?->value ?? $state) {
                        'pending' => 'warning',
                        'approved' => 'success',
                        'rejected' => 'danger',
                        'expired' => 'gray',
                        default => 'gray',
                    })
                    ->formatStateUsing(fn ($state): string => match ($state?->value ?? $state) {
                        'pending' => 'Menunggu',
                        'approved' => 'Disetujui',
                        'rejected' => 'Ditolak',
                        'expired' => 'Kadaluarsa',
                        default => $state,
                    })
                    ->toggleable(),

                TextColumn::make('admin_note')
                    ->label('Catatan Admin')
                    ->limit(50)
                    ->placeholder('-')
                    ->toggleable(),

                TextColumn::make('created_at')
                    ->label('Diajukan')
                    ->dateTime('d/m/Y H:i')
                    ->sortable()
                    ->toggleable(),
            ])
            ->defaultSort('created_at', 'desc')
            ->emptyStateHeading('Belum ada permintaan buka periode')
            ->emptyStateDescription('Ajukan permintaan jika periode sudah terkunci dan kamu perlu menginput data.')
            ->emptyStateIcon('heroicon-o-lock-open')
            ->emptyStateActions([
                Action::make('create')
                    ->label('Ajukan Permintaan')
                    ->url(static::getUrl('create'))
                    ->icon('heroicon-m-plus')
                    ->button(),
            ])
            ->recordActions([
                Action::make('lihat_catatan')
                    ->label('Lihat Catatan')
                    ->icon('heroicon-o-eye')
                    ->color('gray')
                    ->modalHeading('Catatan Admin')
                    ->modalContent(fn (RevisionRequest $record): HtmlString => new HtmlString(
                        '<div class="whitespace-pre-wrap break-words text-sm leading-6 text-gray-700 dark:text-gray-200">'
                        .nl2br(e($record->admin_note))
                        .'</div>'
                    ))
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Tutup')
                    ->visible(fn (RevisionRequest $record): bool => filled($record->admin_note)),

                Action::make('buka_periode')
                    ->label('Buka Periode')
                    ->icon('heroicon-o-arrow-top-right-on-square')
                    ->color('success')
                    ->url(function (RevisionRequest $record): string {
                        $period = $record->submissionPeriod;
                        $month = sprintf('%04d-%02d', $period->period_year, $period->period_month);

                        return url('/unit/input-harian').'?unit_id='.$period->unit_id.'&month='.$month;
                    })
                    ->openUrlInNewTab(false)
                    ->visible(fn (RevisionRequest $record): bool => $record->status === RevisionStatus::Approved),
            ])
            ->toolbarActions([]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListRevisionRequests::route('/'),
            'create' => Pages\CreateRevisionRequest::route('/create'),
        ];
    }
}
