<?php

namespace App\Filament\Unit\Resources;

use App\Filament\Unit\Resources\RevisionRequestResource\Pages;
use App\Models\RevisionRequest;
use App\Models\SubmissionPeriod;
use Carbon\Carbon;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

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
        return parent::getEloquentQuery()->where('user_id', Auth::id());
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('submission_period_id')
                ->label('Periode yang Ingin Dibuka')
                ->options(function () {
                    $unitIds = Auth::user()->units->pluck('id');

                    // Only locked periods; exclude ones that already have pending request from this user
                    $pendingPeriodIds = RevisionRequest::where('user_id', Auth::id())
                        ->where('status', 'pending')
                        ->pluck('submission_period_id');

                    return SubmissionPeriod::whereIn('unit_id', $unitIds)
                        ->where('is_open', false)
                        ->whereNotIn('id', $pendingPeriodIds)
                        ->get()
                        ->mapWithKeys(function ($p) {
                            $bulan = Carbon::create($p->period_year, $p->period_month, 1)
                                ->translatedFormat('F Y');
                            return [$p->id => "{$bulan} — {$p->unit->name}"];
                        });
                })
                ->required()
                ->searchable()
                ->helperText('Hanya periode yang sudah terkunci dan belum ada pengajuan pending yang ditampilkan.'),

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
                    ->searchable(),

                TextColumn::make('submissionPeriod.period_month')
                    ->label('Bulan/Tahun')
                    ->formatStateUsing(fn ($record) =>
                        Carbon::create($record->submissionPeriod->period_year, $record->submissionPeriod->period_month, 1)
                            ->translatedFormat('F Y')
                    ),

                TextColumn::make('reason')
                    ->label('Alasan')
                    ->limit(50),

                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'pending'  => 'warning',
                        'approved' => 'success',
                        'rejected' => 'danger',
                    })
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'pending'  => 'Menunggu',
                        'approved' => 'Disetujui',
                        'rejected' => 'Ditolak',
                    }),

                TextColumn::make('admin_note')
                    ->label('Catatan Admin')
                    ->limit(50)
                    ->placeholder('—'),

                TextColumn::make('created_at')
                    ->label('Diajukan')
                    ->dateTime('d/m/Y H:i')
                    ->sortable(),
            ])
            ->defaultSort('created_at', 'desc')
            ->recordActions([])
            ->toolbarActions([]);
    }

    public static function getPages(): array
    {
        return [
            'index'  => Pages\ListRevisionRequests::route('/'),
            'create' => Pages\CreateRevisionRequest::route('/create'),
        ];
    }
}
