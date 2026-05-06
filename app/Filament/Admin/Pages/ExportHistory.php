<?php

namespace App\Filament\Admin\Pages;

use App\Jobs\ExportLaporanExcelJob;
use App\Jobs\ExportLaporanPdfJob;
use App\Jobs\ExportPdsaPdfJob;
use App\Jobs\SignExportJob;
use App\Models\Export;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Hash;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;

class ExportHistory extends Page
{
    protected static \BackedEnum|string|null $navigationIcon = 'heroicon-o-document-arrow-down';
    protected static ?string $navigationLabel = 'Export History';
    protected static \UnitEnum|string|null $navigationGroup = 'Ekspor & TTD';
    protected static ?int $navigationSort = 1;
    protected string $view = 'filament.admin.pages.export-history';

    #[Url]
    public string $tab = 'all';

    #[Computed]
    public function exports(): Collection
    {
        return Export::with(['user', 'firstSigner', 'secondSigner'])
            ->latest()
            ->get();
    }

    public function downloadAction(): Action
    {
        return Action::make('download')
            ->label('Unduh')
            ->icon('heroicon-o-arrow-down-tray')
            ->url(fn (Export $record) => route('exports.download', $record))
            ->openUrlInNewTab();
    }

    public function previewAction(): Action
    {
        return Action::make('preview')
            ->label('Preview')
            ->icon('heroicon-o-eye')
            ->url(fn (Export $record) => route('exports.preview', $record))
            ->openUrlInNewTab();
    }

    public function signFirstAction(): Action
    {
        return Action::make('signFirst')
            ->label('Tanda Tangani')
            ->icon('heroicon-o-pencil-square')
            ->form([
                Select::make('signer_id')
                    ->label('Penanda Tangan')
                    ->options(fn () => \App\Models\User::whereNotNull('signature_path')->pluck('name', 'id'))
                    ->required(),
                TextInput::make('password')
                    ->label('Password Penanda Tangan')
                    ->password()
                    ->required(),
            ])
            ->action(function (array $data, Export $record): void {
                $signer = \App\Models\User::find($data['signer_id']);
                if (! $signer || ! Hash::check($data['password'], $signer->password)) {
                    Notification::make()->title('Password salah.')->danger()->send();
                    return;
                }
                SignExportJob::dispatch($record->id, $signer->id, auth()->id(), 1);
                Notification::make()->title('Proses tanda tangan dimulai.')->success()->send();
            });
    }

    public function exportUlangAction(): Action
    {
        return Action::make('exportUlang')
            ->label('Export Ulang')
            ->icon('heroicon-o-arrow-path')
            ->requiresConfirmation()
            ->action(function (Export $record): void {
                if (Export::where('user_id', $record->user_id)->where('status', 'processing')->exists()) {
                    Notification::make()
                        ->title('Export Sedang Diproses')
                        ->body('Tunggu export sebelumnya selesai.')
                        ->warning()
                        ->send();
                    return;
                }

                $newExport = Export::create([
                    'user_id' => $record->user_id,
                    'type'    => $record->type,
                    'status'  => 'processing',
                    'filters' => $record->filters,
                ]);

                $filters  = $record->filters ?? [];
                $userId   = $record->user_id;
                $exportId = $newExport->id;

                match ($record->type) {
                    'laporan_rs_pdf'    => ExportLaporanPdfJob::dispatch(
                        $userId, $exportId, 'rs',
                        $filters, $filters['layer_filter'] ?? 'nasional',
                    ),
                    'laporan_rs_excel'  => ExportLaporanExcelJob::dispatch(
                        $userId, $exportId, 'rs',
                        $filters, $filters['layer_filter'] ?? 'nasional',
                    ),
                    'laporan_unit_pdf'  => ExportLaporanPdfJob::dispatch(
                        $userId, $exportId, 'unit', $filters,
                    ),
                    'laporan_unit_excel' => ExportLaporanExcelJob::dispatch(
                        $userId, $exportId, 'unit', $filters,
                    ),
                    'pdsa_pdf'         => ExportPdsaPdfJob::dispatch(
                        $userId, $exportId,
                        array_filter([$filters['pdsa_record_id'] ?? null]),
                    ),
                    default            => null,
                };

                Notification::make()->title('Export ulang dimulai.')->success()->send();
            });
    }
}
