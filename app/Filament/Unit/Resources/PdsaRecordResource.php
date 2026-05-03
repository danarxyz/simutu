<?php

namespace App\Filament\Unit\Resources;

use App\Filament\Unit\Resources\PdsaRecordResource\Pages;
use App\Models\PdsaRecord;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Get;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Textarea;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class PdsaRecordResource extends Resource
{
    protected static ?string $model = PdsaRecord::class;

    protected static \BackedEnum|string|null $navigationIcon = 'heroicon-o-arrow-path';

    protected static ?string $modelLabel = 'PDSA';

    protected static ?string $pluralModelLabel = 'Dokumen PDSA';

    protected static ?string $navigationLabel = 'Dokumen PDSA';

    protected static ?int $navigationSort = 5;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canViewAny(): bool
    {
        return Auth::user()?->hasRole('unit_manager') ?? false;
    }

    public static function canEdit(Model $record): bool
    {
        return (Auth::user()?->hasRole('unit_manager') ?? false)
            && in_array($record->status, ['pending', 'returned']);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->with(['mapping.bookIndicator.indicator']);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Hidden::make('status')->dehydrated(false),
            Hidden::make('admin_note')->dehydrated(false),
            \Filament\Schemas\Components\Section::make('Ada masukan dari admin')
                ->description(fn (\Filament\Schemas\Components\Utilities\Get $get) => $get('admin_note') ?: 'Admin mengembalikan PDSA ini. Silakan perbaiki sebelum menyimpan kembali.')
                ->icon('heroicon-m-exclamation-circle')
                ->visible(fn (Get $get) => $get('status') === 'returned')
                ->schema([]),
            Textarea::make('plan')
                ->label('Plan (Rencana)')
                ->rows(6)
                ->columnSpanFull(),
            Textarea::make('do_description')
                ->label('Do (Pelaksanaan)')
                ->rows(6)
                ->columnSpanFull(),
            Textarea::make('study')
                ->label('Study (Evaluasi)')
                ->rows(6)
                ->columnSpanFull(),
            Textarea::make('action_taken')
                ->label('Act (Tindakan Lanjutan)')
                ->rows(6)
                ->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('mapping.bookIndicator.indicator.judul_indikator')
                    ->label('Indikator')
                    ->limit(40)
                    ->searchable(),
                TextColumn::make('period_label')
                    ->label('Periode')
                    ->state(fn (PdsaRecord $r): string => "TW {$r->trigger_quarter} / {$r->trigger_year_start}"),
                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->color(fn (string $state) => match ($state) {
                        'pending'   => 'warning',
                        'submitted' => 'success',
                        'reviewed'  => 'info',
                        'returned'  => 'danger',
                        default     => 'gray',
                    })
                    ->formatStateUsing(fn (string $state) => match ($state) {
                        'pending'   => 'Belum diisi',
                        'submitted' => 'Menunggu tinjauan',
                        'reviewed'  => 'Diverifikasi',
                        'returned'  => 'Ada masukan',
                        default     => $state,
                    }),
                TextColumn::make('submitted_at')
                    ->label('Disubmit')
                    ->dateTime('d/m/Y H:i')
                    ->placeholder('—'),
            ])
            ->recordActions([
                EditAction::make()
                    ->label(fn (PdsaRecord $r) => $r->status === 'returned' ? 'Perbaiki' : 'Isi')
                    ->icon(fn (PdsaRecord $r) => $r->status === 'returned' ? 'heroicon-m-exclamation-circle' : 'heroicon-m-pencil-square')
                    ->color(fn (PdsaRecord $r) => $r->status === 'returned' ? 'warning' : 'primary')
                    ->visible(fn (PdsaRecord $r) => in_array($r->status, ['pending', 'returned'])),
                ViewAction::make(),
            ])
            ->toolbarActions([])
            ->defaultSort('created_at', 'desc');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListPdsaRecords::route('/'),
            'edit'  => Pages\EditPdsaRecord::route('/{record}/edit'),
        ];
    }
}
