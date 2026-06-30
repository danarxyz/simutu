<?php

namespace App\Filament\Admin\Resources;

use App\Enums\WaEventType;
use App\Filament\Admin\Concerns\ManajemenReadonly;
use App\Filament\Admin\Resources\WaTemplateResource\Pages;
use App\Models\WaTemplate;
use App\Services\Wa\WaTemplateSafety;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Schemas\Components\View;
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
    use ManajemenReadonly;

    protected static ?string $model = WaTemplate::class;

    protected static \BackedEnum|string|null $navigationIcon = 'heroicon-o-chat-bubble-left-ellipsis';

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $modelLabel = 'Template Pesan';

    protected static ?string $pluralModelLabel = 'Daftar Template Pesan';

    protected static ?string $navigationLabel = 'Daftar Template Pesan';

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
                            $set('body', $event->exampleBody());
                        }
                    })
                    ->helperText(fn ($get) => $get('event_type')
                        ? WaEventType::from($get('event_type'))->description()
                        : 'Pilih kapan pesan ini dikirim.'
                    ),

                TextInput::make('name')
                    ->label('Nama Template')
                    ->required()
                    ->maxLength(100)
                    ->helperText('Nama internal untuk identifikasi — tidak tampil ke penerima.')
                    ->rules(fn ($record, $get) => [
                        \Illuminate\Validation\Rule::unique('wa_templates', 'name')
                            ->where('event_type', $get('event_type'))
                            ->ignore($record?->id),
                    ]),

                Toggle::make('is_active')
                    ->label('Aktif')
                    ->default(true)
                    ->helperText('Nonaktifkan jika belum siap digunakan — pesan tidak akan dikirim.'),
            ]),

            Section::make('Isi Pesan')->schema([
                View::make('filament.schemas.wa-body-editor')
                    ->viewData(function ($get) {
                        $eventVal    = $get('event_type');
                        $vars = [];
                        if ($eventVal) {
                            foreach (WaEventType::from($eventVal)->varExamples() as $var => $meta) {
                                $vars[] = ['key' => $var, 'label' => $meta[0], 'example' => $meta[1]];
                            }
                        }

                        return ['eventType' => $eventVal, 'vars' => $vars];
                    }),

                Textarea::make('body')
                    ->label('')
                    ->required()
                    ->live(debounce: 400)
                    ->extraAttributes(['class' => 'hidden']),

                View::make('filament.schemas.wa-template-safety')
                    ->viewData(fn ($get) => [
                        'warnings' => WaTemplateSafety::warnings($get('body')),
                    ]),

                View::make('filament.schemas.wa-body-preview')
                    ->viewData(function ($get) {
                        $body     = $get('body');
                        $eventVal = $get('event_type');
                        $preview  = '';

                        if ($body && $eventVal) {
                            $event    = WaEventType::from($eventVal);
                            $examples = collect($event->varExamples())->map(fn ($m) => $m[1])->all();
                            $preview  = e($body);

                            // Substitusi variabel dengan nilai contoh
                            foreach ($examples as $var => $val) {
                                $preview = str_replace('{{' . $var . '}}', '<span class="text-primary-700 font-medium">' . e($val) . '</span>', $preview);
                            }

                            // Render WA formatting syntax → HTML
                            $preview = preg_replace('/\*([^*\n]+)\*/', '<strong>$1</strong>', $preview);
                            $preview = preg_replace('/_([^_\n]+)_/', '<em>$1</em>', $preview);
                            $preview = preg_replace('/~([^~\n]+)~/', '<del>$1</del>', $preview);
                        }

                        return ['body' => $body, 'eventType' => $eventVal, 'preview' => $preview];
                    }),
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
            ->emptyStateHeading('Belum ada template pesan')
            ->emptyStateDescription('Tambahkan template WhatsApp untuk mengaktifkan notifikasi otomatis.')
            ->emptyStateIcon('heroicon-o-chat-bubble-left-ellipsis')
            ->emptyStateActions([
                \Filament\Actions\Action::make('create')
                    ->label('Tambah Template')
                    ->url(static::getUrl('create'))
                    ->icon('heroicon-m-plus')
                    ->button(),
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
