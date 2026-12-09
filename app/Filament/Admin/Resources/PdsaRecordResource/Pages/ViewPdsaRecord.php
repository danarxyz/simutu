<?php

namespace App\Filament\Admin\Resources\PdsaRecordResource\Pages;

use App\Enums\RecordStatus;
use App\Filament\Admin\Resources\PdsaRecordResource;
use App\Jobs\ExportPdsaPdfJob;
use App\Models\User;
use App\Services\ExportCreationService;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View;

class ViewPdsaRecord extends ViewRecord
{
    protected static string $resource = PdsaRecordResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('export_pdf')
                ->label('Cetak PDF')
                ->icon('heroicon-m-printer')
                ->color('gray')
                ->visible(fn () => $this->record->status === RecordStatus::Reviewed)
                ->action(function () {
                    $export = app(ExportCreationService::class)->create(
                        auth()->id(),
                        'pdsa_pdf',
                        ['pdsa_record_id' => $this->record->id],
                    );

                    if (! $export) {
                        Notification::make()
                            ->title('Export masih diproses')
                            ->body('Tunggu export sebelumnya selesai sebelum mencoba lagi.')
                            ->warning()
                            ->send();

                        return;
                    }

                    ExportPdsaPdfJob::dispatch(
                        auth()->id(),
                        $export->id,
                        [$this->record->id],
                    );
                    Notification::make()
                        ->title('Export PDSA diproses')
                        ->body('Dokumen sedang di-generate. Notifikasi akan dikirim saat selesai.')
                        ->duration(4000)->info()
                        ->send();
                }),
            // Keputusan hanya untuk admin (superadmin juga memegang role ini);
            // manajemen hanya melihat. Diperiksa tiap request, bukan hanya saat
            // halaman dibuka.
            Action::make('review')
                ->authorize(fn (): bool => auth()->user()?->hasRole('admin') ?? false)
                ->label('Beri Keputusan')
                ->icon('heroicon-m-check-badge')
                ->color('primary')
                ->visible(fn () => $this->record->status === RecordStatus::Submitted)
                ->modalHeading('Tinjau PDSA')
                ->modalDescription(fn () => $this->record->mapping?->bookIndicator?->indicator?->judul_indikator)
                ->modalWidth('2xl')
                ->schema(function () {
                    $r = $this->record;

                    return [
                        View::make('filament.schemas.pdsa-preview')
                            ->viewData([
                                'steps' => [
                                    ['label' => 'Plan (Rencana)',           'content' => $r->plan ?? ''],
                                    ['label' => 'Do (Pelaksanaan)',         'content' => $r->do_description ?? ''],
                                    ['label' => 'Study (Evaluasi)',         'content' => $r->study ?? ''],
                                    ['label' => 'Act (Tindakan Lanjutan)', 'content' => $r->action_taken ?? ''],
                                ],
                            ]),
                        Select::make('status')
                            ->label('Keputusan')
                            ->options([
                                'reviewed' => 'PDSA sudah baik — verifikasi',
                                'returned' => 'Perlu diperbaiki — kembalikan ke unit',
                            ])
                            ->required()
                            ->live(),
                        Textarea::make('admin_note')
                            ->label('Catatan untuk unit')
                            ->placeholder('Contoh: "Di bagian Plan: tujuan perbaikan perlu lebih spesifik. Di bagian Study: cantumkan data sebelum dan sesudah."')
                            ->hint('Sebutkan bagian mana (Plan/Do/Study/Act) yang perlu diperbaiki.')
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
                        $periode = "Triwulan {$this->record->trigger_quarter} {$this->record->trigger_year_start}";
                        $unitEditUrl = \App\Filament\Unit\Resources\PdsaRecordResource::getUrl(
                            'edit',
                            ['record' => $this->record->id],
                            panel: 'unit',
                        );
                        if ($data['status'] === 'reviewed') {
                            Notification::make()
                                ->title('PDSA Disetujui')
                                ->body("PDSA Anda untuk {$periode} telah disetujui.")
                                ->success()
                                ->actions([
                                    Action::make('lihat')
                                        ->label('Lihat PDSA')
                                        ->url($unitEditUrl),
                                ])
                                ->sendToDatabase($unitManager);
                        } else {
                            Notification::make()
                                ->title('PDSA Dikembalikan')
                                ->body("PDSA Anda untuk {$periode} dikembalikan. Silakan periksa catatan admin.")
                                ->warning()
                                ->actions([
                                    Action::make('lihat')
                                        ->label('Lihat PDSA')
                                        ->url($unitEditUrl),
                                ])
                                ->sendToDatabase($unitManager);
                        }
                    }

                    Notification::make()
                        ->title('Tinjauan berhasil disimpan')
                        ->duration(3000)->success()
                        ->send();
                    $this->refreshFormData(['status']);
                }),
        ];
    }
}
