<?php

namespace App\Filament\Admin\Resources;

use App\Enums\WaEventType;
use App\Filament\Admin\Concerns\DirekturReadonly;
use App\Filament\Admin\Resources\WaTemplateResource\Pages;
use App\Models\WaTemplate;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class WaTemplateResource extends Resource
{
    use DirekturReadonly;

    protected static ?string $model = WaTemplate::class;

    protected static \BackedEnum|string|null $navigationIcon = 'heroicon-o-chat-bubble-left-ellipsis';

    protected static ?string $modelLabel = 'Template Pesan';

    protected static ?string $pluralModelLabel = 'Template Pesan';

    protected static ?string $navigationLabel = 'Template Pesan';

    protected static \UnitEnum|string|null $navigationGroup = 'Notifikasi WA';

    protected static ?int $navigationSort = 1;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Informasi Template')->schema([
                Select::make('event_type')
                    ->label('Jenis Event')
                    ->options(collect(WaEventType::cases())->mapWithKeys(fn ($e) => [$e->value => $e->label()]))
                    ->required()
                    ->live()
                    ->afterStateUpdated(function ($state, $set) {
                        if ($state) {
                            $event = WaEventType::from($state);
                            $set('available_vars', $event->availableVars());
                        }
                    }),

                TextInput::make('name')
                    ->label('Nama Template')
                    ->required()
                    ->maxLength(255),

                Toggle::make('is_active')
                    ->label('Aktif')
                    ->default(true),
            ]),

            Section::make('Isi Pesan')->schema([
                Placeholder::make('vars_hint')
                    ->label('Variabel Tersedia')
                    ->content(fn ($get) => collect($get('available_vars') ?? [])
                        ->map(fn ($v) => '{{' . $v . '}}')
                        ->join(' · ')
                    ),

                Textarea::make('body')
                    ->label('Teks Pesan')
                    ->required()
                    ->rows(6)
                    ->helperText('Gunakan variabel di atas untuk menyisipkan data dinamis.'),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('Nama Template')->searchable(),
                TextColumn::make('event_type')->label('Event')->formatStateUsing(fn ($state) => $state->label()),
                IconColumn::make('is_active')->label('Aktif')->boolean(),
                TextColumn::make('rules_count')->label('Aturan')->counts('rules'),
                TextColumn::make('updated_at')->label('Diperbarui')->since(),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()->requiresConfirmation(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index'  => Pages\ListWaTemplates::route('/'),
            'create' => Pages\CreateWaTemplate::route('/create'),
            'edit'   => Pages\EditWaTemplate::route('/{record}/edit'),
        ];
    }
}
