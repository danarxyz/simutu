<?php

namespace App\Filament\Admin\Resources\AtlRecordResource\Pages;

use App\Enums\RecordStatus;
use App\Enums\SatuanPengukur;
use App\Enums\TargetType;
use App\Filament\Admin\Resources\AtlRecordResource;
use App\Models\User;
use App\Services\LaporanService;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View;

class ViewAtlRecord extends ViewRecord
{
    protected static string $resource = AtlRecordResource::class;

    protected function getHeaderActions(): array
    {
        return [
            // Keputusan hanya untuk admin (superadmin juga memegang role ini);
            // manajemen hanya melihat. Diperiksa tiap request, bukan hanya saat
            // halaman dibuka.
            Action::make('review')
                ->authorize(fn (): bool => auth()->user()?->hasRole('admin') ?? false)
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
                    $target = $snapshot['target_pencapaian'] ?? null;
                    $type = $snapshot['target_type'] ?? 'maximize';
                    $targetStr = $target !== null ? SatuanPengukur::Persentase->targetLabel((float) $target, TargetType::tryFrom((string) $type) ?? TargetType::Maximize) : '—';

                    $capaian = app(LaporanService::class)
                        ->getCapaianBulanan($record->mapping_id, $record->period_year, $record->period_month);
                    $capaianStr = $capaian['capaian_persen'] !== null ? "{$capaian['capaian_persen']}%" : '—';

                    $periode = Carbon::createFromDate($record->period_year, $record->period_month, 1)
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
                        'status' => $data['status'],
                        'admin_note' => $data['status'] === 'returned' ? ($data['admin_note'] ?? null) : null,
                    ]);

                    $unitManager = User::find($this->record->submitted_by);
                    if ($unitManager) {
                        $periode = "{$this->record->period_month}/{$this->record->period_year}";
                        if ($data['status'] === 'reviewed') {
                            Notification::make()
                                ->title('ATL Disetujui')
                                ->body("ATL Anda untuk periode {$periode} telah disetujui.")
                                ->success()
                                ->actions([
                                    Action::make('lihat')
                                        ->label('Lihat ATL')
                                        ->url(\App\Filament\Unit\Resources\AtlRecordResource::getUrl('view', ['record' => $this->record->id])),
                                ])
                                ->sendToDatabase($unitManager);
                        } else {
                            Notification::make()
                                ->title('ATL Dikembalikan')
                                ->body("ATL Anda untuk periode {$periode} dikembalikan. Silakan periksa catatan admin.")
                                ->warning()
                                ->actions([
                                    Action::make('lihat')
                                        ->label('Lihat ATL')
                                        ->url(\App\Filament\Unit\Resources\AtlRecordResource::getUrl('view', ['record' => $this->record->id])),
                                ])
                                ->sendToDatabase($unitManager);
                        }
                    }

                    Notification::make()
                        ->title('Keputusan berhasil disimpan')
                        ->duration(3000)->success()
                        ->send();
                    $this->refreshFormData(['status']);
                }),
        ];
    }
}
