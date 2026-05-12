<?php

namespace App\Filament\Admin\Resources;

use App\Enums\WaEventType;
use App\Filament\Admin\Concerns\ManajemenReadonly;
use App\Filament\Admin\Resources\WaTemplateResource\Pages;
use App\Models\WaTemplate;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\Action as FormAction;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\HtmlString;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class WaTemplateResource extends Resource
{
    use ManajemenReadonly;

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
                    })
                    ->helperText(fn ($get) => $get('event_type')
                        ? WaEventType::from($get('event_type'))->description()
                        : 'Pilih kapan pesan ini dikirim.'
                    ),

                TextInput::make('name')
                    ->label('Nama Template')
                    ->required()
                    ->maxLength(255)
                    ->helperText('Nama internal untuk identifikasi — tidak tampil ke penerima.')
                    ->rules(fn ($record, $get) => [
                        \Illuminate\Validation\Rule::unique('wa_templates', 'name')
                            ->where('event_type', $get('event_type'))
                            ->ignore($record?->id),
                    ]),

                Toggle::make('is_active')
                    ->label('Aktif')
                    ->default(true)
                    ->helperText('Template tidak aktif disimpan sebagai draft dan tidak akan dikirim. Beberapa template aktif per event diizinkan — masing-masing dikontrol lewat Aturan Notifikasi.'),
            ]),

            Section::make('Isi Pesan')->schema([
                Placeholder::make('vars_hint')
                    ->label('Variabel Tersedia')
                    ->content(function ($get) {
                        $eventVal = $get('event_type');
                        if (! $eventVal) {
                            return new HtmlString('<p class="text-sm text-gray-400 italic">Pilih Jenis Event untuk melihat variabel yang tersedia.</p>');
                        }
                        $event   = WaEventType::from($eventVal);
                        $rows    = collect($event->varExamples())
                            ->map(fn ($meta, $var) => sprintf(
                                '<div class="flex items-start gap-3 py-2 border-b border-gray-100 last:border-0">'
                                . '<code class="shrink-0 rounded bg-gray-100 px-2 py-0.5 text-xs font-mono text-gray-700">{{%s}}</code>'
                                . '<div><p class="text-xs font-medium text-gray-700">%s</p>'
                                . '<p class="text-xs text-gray-400">Contoh: <em>%s</em></p></div>'
                                . '</div>',
                                e($var), e($meta[0]), e($meta[1])
                            ))
                            ->join('');
                        return new HtmlString('<div class="divide-y divide-gray-100">' . $rows . '</div>');
                    }),

                Textarea::make('body')
                    ->label('Teks Pesan')
                    ->required()
                    ->live(debounce: 400)
                    ->rows(7)
                    ->helperText('Salin variabel dari tabel di atas (termasuk kurung kurawal ganda) ke dalam teks.')
                    ->hintActions([
                        FormAction::make('fillExample')
                            ->label('Gunakan Contoh')
                            ->icon('heroicon-o-sparkles')
                            ->action(function ($get, $set) {
                                $eventVal = $get('event_type');
                                if ($eventVal) {
                                    $set('body', WaEventType::from($eventVal)->exampleBody());
                                }
                            }),
                    ]),

                Placeholder::make('body_preview')
                    ->label('Preview Pesan')
                    ->content(function ($get) {
                        $body     = $get('body');
                        $eventVal = $get('event_type');

                        if (! $body || ! $eventVal) {
                            return new HtmlString('<p class="text-sm text-gray-400 italic">Preview akan muncul saat Anda mulai mengetik pesan.</p>');
                        }

                        $event    = WaEventType::from($eventVal);
                        $examples = collect($event->varExamples())->map(fn ($m) => $m[1])->all();
                        $preview = e($body);
                        foreach ($examples as $var => $val) {
                            $preview = str_replace('{{' . $var . '}}', '<strong class="text-primary-700">' . e($val) . '</strong>', $preview);
                        }

                        return new HtmlString(
                            '<div class="rounded-lg bg-gray-50 border border-gray-200 px-4 py-3 text-sm text-gray-700 leading-relaxed whitespace-pre-wrap font-mono">'
                            . $preview
                            . '</div>'
                            . '<p class="mt-1 text-xs text-gray-400">Nilai <strong class="text-primary-700">berwarna</strong> = contoh nilai variabel.</p>'
                        );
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
