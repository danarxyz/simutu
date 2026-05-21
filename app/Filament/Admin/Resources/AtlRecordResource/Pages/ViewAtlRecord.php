<?php

namespace App\Filament\Admin\Resources\AtlRecordResource\Pages;

use App\Enums\RecordStatus;
use App\Filament\Admin\Resources\AtlRecordResource;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\View;
use Filament\Forms\Components\Textarea;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Resources\Pages\ViewRecord;

class ViewAtlRecord extends ViewRecord
{
    protected static string $resource = AtlRecordResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('review')
                ->label('Beri Keputusan')
                ->icon('heroicon-m-check-badge')
                ->color('primary')
                ->visible(fn () => $this->record->status === RecordStatus::Submitted)
                ->modalHeading('Tinjau Analisa')
                ->modalDescription(fn () => $this->record->mapping?->bookIndicator?->indicator?->judul_indikator)
                ->modalWidth('2xl')
                ->form(function (): array {
                    $record = $this->record;
                    $snapshot = $record->mapping?->bookIndicator?->snapshot_data ?? [];
                    $target   = $snapshot['target_pencapaian'] ?? null;
                    $type     = $snapshot['target_type'] ?? 'maximize';
                    $symbol   = $type === 'maximize' ? '≥' : '≤';
                    $targetStr = $target !== null ? "{$symbol} {$target}%" : '—';

                    $capaian = app(\App\Services\LaporanService::class)
                        ->getCapaianBulanan($record->mapping_id, $record->period_year, $record->period_month);
                    $capaianStr = $capaian['capaian_persen'] !== null ? "{$capaian['capaian_persen']}%" : '—';

                    $periode = \Carbon\Carbon::createFromDate($record->period_year, $record->period_month, 1)
                        ->locale('id')->isoFormat('MMMM YYYY');

                    return [
                        View::make('filament.schemas.atl-context')
                            ->viewData(['periode' => $periode, 'targetStr' => $targetStr, 'capaianStr' => $capaianStr]),
                        View::make('filament.schemas.text-display')
                            ->viewData(['label' => 'Analisa penyebab', 'content' => $record->root_cause ?? '—']),
                        View::make('filament.schemas.text-display')
                            ->viewData(['label' => 'Rencana tindak lanjut', 'content' => $record->action_plan ?? '—']),
                        Select::make('status')
                            ->label('Keputusan')
                            ->options([
                                'reviewed' => 'Analisa sudah baik — verifikasi',
                                'returned' => 'Perlu diperbaiki — kembalikan ke unit',
                            ])
                            ->required()
                            ->live(),
                        Textarea::make('admin_note')
                            ->label('Catatan untuk unit')
                            ->placeholder('Contoh: "Analisa penyebab terlalu umum, perlu data spesifik. Rencana tindak lanjut belum ada target waktu."')
                            ->hint('Sebutkan bagian mana (Analisa Penyebab / Rencana Tindak Lanjut) yang perlu diperbaiki.')
                            ->rows(4)
                            ->required()
                            ->visible(fn (Get $get) => $get('status') === 'returned'),
                    ];
                })
                ->action(function (array $data) {
                    $this->record->update([
                        'status'     => $data['status'],
                        'admin_note' => $data['status'] === 'returned' ? ($data['admin_note'] ?? null) : null,
                    ]);

                    $unitManager = \App\Models\User::find($this->record->submitted_by);
                    if ($unitManager) {
                        $periode = "{$this->record->period_month}/{$this->record->period_year}";
                        if ($data['status'] === 'reviewed') {
                            \Filament\Notifications\Notification::make()
                                ->title('ATL Disetujui')
                                ->body("ATL Anda untuk periode {$periode} telah disetujui.")
                                ->success()
                                ->actions([
                                    \Filament\Actions\Action::make('lihat')
                                        ->label('Lihat ATL')
                                        ->url(\App\Filament\Unit\Resources\AtlRecordResource::getUrl('view', ['record' => $this->record->id])),
                                ])
                                ->sendToDatabase($unitManager);
                        } else {
                            \Filament\Notifications\Notification::make()
                                ->title('ATL Dikembalikan')
                                ->body("ATL Anda untuk periode {$periode} dikembalikan. Silakan periksa catatan admin.")
                                ->warning()
                                ->actions([
                                    \Filament\Actions\Action::make('lihat')
                                        ->label('Lihat ATL')
                                        ->url(\App\Filament\Unit\Resources\AtlRecordResource::getUrl('view', ['record' => $this->record->id])),
                                ])
                                ->sendToDatabase($unitManager);
                        }
                    }

                    \Filament\Notifications\Notification::make()
                        ->title('Keputusan berhasil disimpan')
                        ->duration(3000)->success()
                        ->send();
                    $this->refreshFormData(['status']);
                }),
        ];
    }
}
