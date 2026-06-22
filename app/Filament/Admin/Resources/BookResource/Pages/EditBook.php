<?php

namespace App\Filament\Admin\Resources\BookResource\Pages;

use App\Enums\BookStatus;
use App\Enums\ExportStatus;
use App\Filament\Admin\Resources\BookResource;
use App\Jobs\ExportKamusPdfJob;
use App\Models\Export;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Enums\Width;

class EditBook extends EditRecord
{
    protected static string $resource = BookResource::class;

    protected static ?string $navigationLabel = 'Informasi';

    protected static \BackedEnum|string|null $navigationIcon = 'heroicon-o-information-circle';

    public function getMaxContentWidth(): Width|string|null
    {
        return Width::Full;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('activate')
                ->label('Aktifkan Buku')
                ->icon('heroicon-o-check-circle')
                ->color('success')
                ->visible(fn () => in_array($this->getRecord()->status, [BookStatus::Draft, BookStatus::Archived], true))
                ->modalHeading(fn () => BookResource::getActivationConfirmation($this->getRecord())['heading'])
                ->modalDescription(fn () => BookResource::getActivationConfirmation($this->getRecord())['description'])
                ->modalSubmitActionLabel(fn () => BookResource::getActivationConfirmation($this->getRecord())['submit_label'])
                ->requiresConfirmation()
                ->action(function (): void {
                    BookResource::activateBook($this->getRecord());

                    if ($this->getRecord()->fresh()->status === BookStatus::Active) {
                        $this->redirect($this->getResource()::getUrl('index'), navigate: true);
                    }
                }),
            Action::make('archive')
                ->label('Arsipkan Buku')
                ->icon('heroicon-o-archive-box')
                ->color('warning')
                ->visible(fn () => $this->getRecord()->status === BookStatus::Active)
                ->requiresConfirmation()
                ->modalHeading('Arsipkan buku ini?')
                ->modalSubmitActionLabel('Ya, Arsipkan')
                ->action(function (): void {
                    BookResource::archiveBook($this->getRecord());
                    $this->redirect($this->getResource()::getUrl('index'), navigate: true);
                }),
            Action::make('buat_kamus_rs')
                ->label('Buat PDF Kamus RS')
                ->icon('heroicon-o-document-arrow-down')
                ->color('primary')
                ->requiresConfirmation()
                ->modalHeading('Buat Kamus Profil Mutu RS')
                ->modalDescription(fn () => 'Akan men-generate PDF Kamus RS Tahun '.$this->getRecord()->year.' yang berisi seluruh indikator (INM, IMP-RS, IMP-Unit). File tersedia di Export History setelah selesai diproses.')
                ->modalSubmitActionLabel('Ya, Buat PDF')
                ->action(function (): void {
                    $book = $this->getRecord();

                    $export = Export::create([
                        'user_id' => auth()->id(),
                        'type' => 'kamus_rs',
                        'status' => ExportStatus::Processing,
                        'filters' => ['book_id' => $book->id, 'tahun' => $book->year],
                    ]);

                    ExportKamusPdfJob::dispatch(
                        bookId: $book->id,
                        type: 'rs',
                        userId: auth()->id(),
                        exportId: $export->id,
                    );

                    Notification::make()
                        ->title('Kamus RS sedang diproses')
                        ->body('PDF Kamus Profil Mutu RS sedang di-generate. Notifikasi dikirim saat selesai.')
                        ->duration(5000)
                        ->info()
                        ->send();
                }),
            DeleteAction::make()
                ->visible(fn () => $this->getRecord()->status === BookStatus::Draft),
            $this->getCancelFormAction()
                ->label('Batal Edit')
                ->requiresConfirmation()
                ->modalHeading('Konfirmasi Pembatalan')
                ->modalDescription('Apakah Anda yakin ingin membatalkan? Perubahan yang belum disimpan akan hilang.')
                ->modalSubmitActionLabel('Ya, Batal')
                ->modalCancelActionLabel('Kembali'),
            $this->getSaveFormAction()->label('Simpan Perubahan')->formId('form'),
        ];
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    protected function getFormActions(): array
    {
        return [];
    }
}
