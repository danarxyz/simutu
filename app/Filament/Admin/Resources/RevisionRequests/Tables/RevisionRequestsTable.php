<?php

namespace App\Filament\Admin\Resources\RevisionRequests\Tables;

use App\Models\RevisionRequest;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Forms\Components\Textarea;
use Filament\Tables\Table;

class RevisionRequestsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('submissionPeriod.unit.name')->label('Unit'),
                TextColumn::make('submissionPeriod.period_month')->label('Bulan'),
                TextColumn::make('submissionPeriod.period_year')->label('Tahun'),
                TextColumn::make('user.name')->label('Diminta Oleh'),
                TextColumn::make('reason')->label('Alasan')->limit(50),
                TextColumn::make('status')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'pending' => 'warning',
                        'approved' => 'success',
                        'rejected' => 'danger',
                    }),
                TextColumn::make('admin_note')->label('Catatan Admin')->limit(50),
            ])
            ->filters([
                //
            ])
            ->recordActions([
                Action::make('approve')
                    ->label('Approve')
                    ->color('success')
                    ->icon('heroicon-o-check')
                    ->requiresConfirmation()
                    ->form([
                        Textarea::make('admin_note')
                            ->label('Catatan Admin')
                            ->required(),
                    ])
                    ->action(function (RevisionRequest $record, array $data): void {
                        $record->update([
                            'status' => 'approved',
                            'admin_note' => $data['admin_note']
                        ]);
                    })
                    ->visible(fn (RevisionRequest $record): bool => $record->status === 'pending'),
                    
                Action::make('reject')
                    ->label('Reject')
                    ->color('danger')
                    ->icon('heroicon-o-x-mark')
                    ->requiresConfirmation()
                    ->form([
                        Textarea::make('admin_note')
                            ->label('Alasan Penolakan')
                            ->required(),
                    ])
                    ->action(function (RevisionRequest $record, array $data): void {
                        $record->update([
                            'status' => 'rejected',
                            'admin_note' => $data['admin_note']
                        ]);
                    })
                    ->visible(fn (RevisionRequest $record): bool => $record->status === 'pending'),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
