<?php

namespace App\Filament\Admin\Resources\RevisionRequests\Tables;

use Carbon\Carbon;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class RevisionRequestsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            // Periode dimuat tanpa filter unit: pengguna manajemen yang juga
            // penanggung jawab unit lain tetap melihat unit dan periode pengajuan.
            ->modifyQueryUsing(fn (Builder $query) => $query->with([
                'submissionPeriod' => fn ($relation) => $relation->withoutGlobalScopes(),
                'submissionPeriod.unit',
            ]))
            ->columns([
                TextColumn::make('submissionPeriod.unit.name')
                    ->label('Unit')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('submissionPeriod.period_month')
                    ->label('Periode')
                    ->formatStateUsing(fn ($record) => $record->submissionPeriod
                        ? Carbon::create(
                            $record->submissionPeriod->period_year,
                            $record->submissionPeriod->period_month,
                            1
                        )->translatedFormat('F Y')
                        : '-')
                    ->sortable()
                    ->toggleable(),

                TextColumn::make('user.name')
                    ->label('Diajukan Oleh')
                    ->searchable()
                    ->toggleable(),

                TextColumn::make('status')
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

                TextColumn::make('created_at')
                    ->label('Diajukan')
                    ->dateTime('d/m/Y H:i')
                    ->sortable()
                    ->toggleable(),

                TextColumn::make('reason')
                    ->label('Alasan')
                    ->limit(40)
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('admin_note')
                    ->label('Catatan Admin')
                    ->limit(40)
                    ->placeholder('-')
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                //
            ])
            ->emptyStateHeading('Tidak ada permintaan buka periode')
            ->emptyStateDescription('Semua permintaan sudah ditangani.')
            ->emptyStateIcon('heroicon-o-check-circle')
            ->recordActions([
                ViewAction::make()->label('Review'),
            ])
            ->toolbarActions([]);
    }
}
