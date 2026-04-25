<?php

namespace App\Filament\Pages\Auth;

use Filament\Auth\Pages\EditProfile as BaseEditProfile;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

class EditProfile extends BaseEditProfile
{
    public function form(Schema $schema): Schema
    {
        return $schema->components([
            $this->getNameFormComponent(),
            TextInput::make('username')
                ->label('Username')
                ->required()
                ->maxLength(50)
                ->unique(ignoreRecord: true),
            $this->getPasswordFormComponent(),
            $this->getPasswordConfirmationFormComponent(),
            TextInput::make('phone_number')
                ->label('Nomor WhatsApp')
                ->tel()
                ->nullable()
                ->maxLength(20),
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
        ]);
    }
}
