<?php

namespace App\Filament\Pages\Auth;

use App\Jobs\ProcessSignatureImageJob;
use Filament\Auth\Pages\EditProfile as BaseEditProfile;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;

class EditProfile extends BaseEditProfile
{
    protected function getFormActions(): array
    {
        return [
            $this->getCancelFormAction()->label('Batal Edit'),
            $this->getSaveFormAction()->label('Simpan Perubahan'),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [$this->getCancelFormAction()->label('Batal Edit')];
    }

    protected function afterSave(): void
    {
        $user = $this->getRecord();

        if ($user->wasChanged('phone_number')) {
            $user->forceFill(['wa_confirmed_at' => null])->saveQuietly();
        }

        if ($user->wasChanged('signature_path') && $user->signature_path) {
            ProcessSignatureImageJob::dispatch($user->id)->onQueue('default');
        }
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Informasi Pribadi')
                ->description('Kelola informasi dasar dan kontak profil Anda.')
                ->icon('heroicon-o-user')
                ->schema([
                    Grid::make(2)->schema([
                        $this->getNameFormComponent(),
                        TextInput::make('username')
                            ->label('Username')
                            ->required()
                            ->maxLength(50)
                            ->unique(ignoreRecord: true),
                        TextInput::make('phone_number')
                            ->label('Nomor WhatsApp')
                            ->tel()
                            ->nullable()
                            ->maxLength(15)
                            ->columnSpanFull()
                            ->dehydrateStateUsing(function (?string $state): ?string {
                                if (blank($state)) {
                                    return $state;
                                }
                                $digits = preg_replace('/\D/', '', $state);

                                return preg_replace('/^0/', '62', $digits);
                            }),
                    ]),
                ]),

            Section::make('Tanda Tangan Digital')
                ->description('Unggah tanda tangan digital untuk keperluan pengesahan dokumen secara elektronik.')
                ->icon('heroicon-o-pencil-square')
                ->schema([
                    FileUpload::make('signature_path')
                        ->label('Tanda Tangan Digital')
                        ->helperText('Upload gambar tanda tangan (PNG transparan direkomendasikan). Hanya dapat diakses secara internal. Maksimal ukuran 2MB.')
                        ->image()
                        ->nullable()
                        ->disk('local')
                        ->directory('signatures')
                        ->visibility('private')
                        ->imageEditor()
                        ->maxSize(2048),
                ]),

            Section::make('Keamanan Akun')
                ->description('Pastikan akun Anda menggunakan kata sandi yang kuat dan aman. Kosongkan jika tidak ingin mengubah.')
                ->icon('heroicon-o-lock-closed')
                ->schema([
                    Grid::make(2)->schema([
                        $this->getPasswordFormComponent(),
                        $this->getPasswordConfirmationFormComponent(),
                    ]),
                ]),

            Section::make('Notifikasi WhatsApp')
                ->description('Atur apakah kamu mau menerima pengingat dari sistem lewat WhatsApp.')
                ->icon('heroicon-o-chat-bubble-left-ellipsis')
                ->visible(fn () => auth()->user()?->hasAnyRole(['pengisi_data_unit', 'penanggungjawab_unit']))
                ->schema([
                    Toggle::make('wa_opt_out')
                        ->label('Terima notifikasi WhatsApp dari sistem')
                        ->helperText('Jika dinonaktifkan, sistem tidak akan mengirim pengingat WA ke nomor kamu.')
                        ->afterStateHydrated(fn (Toggle $component, $state) => $component->state(! $state))
                        ->dehydrateStateUsing(fn ($state) => ! $state)
                        ->default(true),
                ]),

            Section::make('Notifikasi Aplikasi')
                ->description('Pengingat yang muncul langsung di perangkat ini, terpisah dari WhatsApp.')
                ->icon('heroicon-o-bell-alert')
                ->visible(fn () => filled(config('services.webpush.public_key')))
                ->schema([
                    View::make('filament.components.push-toggle'),
                ]),
        ]);
    }
}
