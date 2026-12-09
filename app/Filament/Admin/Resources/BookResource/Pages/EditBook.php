<?php

namespace App\Filament\Admin\Resources\BookResource\Pages;

use App\Enums\BookStatus;
use App\Filament\Admin\Resources\BookResource;
use App\Models\Book;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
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
            // Halaman ini hanya memeriksa akses saat dibuka; aksi khusus memeriksa
            // sendiri dengan aturan edit yang sama (manajemen hanya melihat).
            Action::make('salinDariBukuLain')
                ->authorize(fn (): bool => BookResource::canEdit($this->getRecord()))
                ->label('Salin dari Buku Lain')
                ->icon('heroicon-o-document-duplicate')
                ->color('gray')
                ->visible(fn () => $this->getRecord()->status === BookStatus::Draft)
                ->modalHeading('Salin Indikator & Pemetaan dari Buku Lain')
                ->form([
                    Select::make('source_book_id')
                        ->label('Salin dari Buku')
                        ->options(fn () => Book::query()
                            ->where('id', '!=', $this->getRecord()->id)
                            ->orderByDesc('year')
                            ->get()
                            ->mapWithKeys(fn ($b) => [$b->id => "{$b->year}: {$b->title} ({$b->status->getLabel()})"])
                            ->toArray()
                        )
                        ->required()
                        ->searchable(),
                    Toggle::make('include_mappings')
                        ->label('Salin pemetaan unit juga')
                        ->default(true)
                        ->helperText('Jika aktif, unit mapping dari buku sumber juga akan disalin.'),
                ])
                ->action(function (array $data): void {
                    $sourceBook = Book::findOrFail($data['source_book_id']);
                    $record = $this->getRecord();
                    $copied = BookResource::copyFromBook($record, $sourceBook, $data['include_mappings']);

                    activity('master')
                        ->causedBy(auth()->user())
                        ->performedOn($record)
                        ->withProperties([
                            'subject_label' => "{$record->title} ({$record->year})",
                            'attributes' => [
                                'salin_dari' => "Buku {$sourceBook->year} ({$sourceBook->title})",
                                'jumlah_indikator' => $copied,
                                'termasuk_pemetaan' => $data['include_mappings'] ? 'Ya' : 'Tidak',
                            ],
                            'old' => [
                                'salin_dari' => '-',
                                'jumlah_indikator' => 0,
                                'termasuk_pemetaan' => '-',
                            ],
                        ])
                        ->log('copied');

                    Notification::make()
                        ->title("{$copied} indikator berhasil disalin dari Buku {$sourceBook->year}")
                        ->duration(3000)->success()
                        ->send();

                    $this->refreshFormData(['title', 'year', 'status']);
                }),
            Action::make('activate')
                ->authorize(fn (): bool => BookResource::canEdit($this->getRecord()))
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
                ->authorize(fn (): bool => BookResource::canEdit($this->getRecord()))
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
