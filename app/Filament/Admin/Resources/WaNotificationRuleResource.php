<?php

namespace App\Filament\Admin\Resources;

use App\Filament\Admin\Concerns\ManajemenReadonly;
use App\Filament\Admin\Resources\WaNotificationRuleResource\Pages;
use App\Models\WaNotificationRule;
use App\Models\WaTemplate;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class WaNotificationRuleResource extends Resource
{
    use ManajemenReadonly;

    protected static ?string $model = WaNotificationRule::class;

    protected static \BackedEnum|string|null $navigationIcon = 'heroicon-o-cog-6-tooth';

    protected static ?string $modelLabel = 'Aturan Pengiriman';

    protected static ?string $pluralModelLabel = 'Daftar Aturan Notifikasi WA';

    protected static ?string $navigationLabel = 'Daftar Aturan Notifikasi WA';

    protected static \UnitEnum|string|null $navigationGroup = 'Notifikasi WA';

    protected static ?int $navigationSort = 2;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Template & Status')->schema([
                Select::make('wa_template_id')
                    ->label('Template Pesan')
                    ->options(
                        WaTemplate::where('is_active', true)
                            ->get()
                            ->mapWithKeys(fn ($t) => [$t->id => "[{$t->event_type->label()}] {$t->name}"])
                    )
                    ->required()
                    ->searchable(),

                Toggle::make('is_active')
                    ->label('Aktif')
                    ->default(true),
            ]),

            Section::make('Penerima')->schema([
                Select::make('recipients_type')
                    ->label('Jenis Penerima')
                    ->options([
                        'pic'            => 'PIC Unit',
                        'all_unit_users' => 'Semua User Unit',
                        'role'           => 'Berdasarkan Role',
                    ])
                    ->default('pic')
                    ->required()
                    ->live()
                    ->dehydrated(false)
                    ->afterStateHydrated(fn ($component, $record) =>
                        $component->state($record?->recipients['type'] ?? 'pic')
                    ),

                CheckboxList::make('recipients_roles')
                    ->label('Role Penerima')
                    ->options([
                        'pengisi_data_unit'    => 'Operator Unit',
                        'penanggungjawab_unit' => 'Manajer Unit',
                    ])
                    ->dehydrated(false)
                    ->visible(fn ($get) => $get('recipients_type') === 'role')
                    ->afterStateHydrated(fn ($component, $record) =>
                        $component->state($record?->recipients['roles'] ?? [])
                    ),
            ]),

            Section::make('Jadwal Pengiriman')->schema([
                TextInput::make('timing_offset_days')
                    ->label('Offset Hari dari Deadline')
                    ->helperText('Negatif = sebelum deadline. Contoh: -3 = H-3. Kosongkan untuk langsung kirim.')
                    ->integer()
                    ->nullable()
                    ->dehydrated(false)
                    ->afterStateHydrated(fn ($component, $record) =>
                        $component->state($record?->timing['offset_days'] ?? null)
                    ),

                TimePicker::make('timing_time')
                    ->label('Jam Pengiriman')
                    ->default('08:00')
                    ->nullable()
                    ->dehydrated(false)
                    ->afterStateHydrated(fn ($component, $record) =>
                        $component->state($record?->timing['time'] ?? '08:00')
                    ),
            ]),

            Section::make('Kondisi')->schema([
                Toggle::make('conditions_only_incomplete')
                    ->label('Hanya Unit yang Belum Lengkap Input')
                    ->dehydrated(false)
                    ->afterStateHydrated(fn ($component, $record) =>
                        $component->state($record?->conditions['only_incomplete'] ?? false)
                    ),
            ]),
        ]);
    }

    public static function buildJsonFields(array $data): array
    {
        $data['recipients'] = ['type' => $data['recipients_type']];
        if ($data['recipients_type'] === 'role') {
            $data['recipients']['roles'] = $data['recipients_roles'] ?? [];
        }

        $data['timing'] = null;
        if (filled($data['timing_offset_days'])) {
            $data['timing'] = [
                'offset_days' => (int) $data['timing_offset_days'],
                'time'        => $data['timing_time'] ?? '08:00',
            ];
        }

        $data['conditions'] = null;
        if (! empty($data['conditions_only_incomplete'])) {
            $data['conditions'] = ['only_incomplete' => true];
        }

        unset($data['recipients_type'], $data['recipients_roles'], $data['timing_offset_days'], $data['timing_time'], $data['conditions_only_incomplete']);

        return $data;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('template.name')->label('Template')->searchable(),
                TextColumn::make('template.event_type')
                    ->label('Event')
                    ->formatStateUsing(fn ($state) => $state->label()),
                TextColumn::make('recipients')
                    ->label('Penerima')
                    ->formatStateUsing(function ($state) {
                        $data = is_string($state) ? json_decode($state, true) : $state;

                        return match ($data['type'] ?? '') {
                            'pic'            => 'PIC Unit',
                            'all_unit_users' => 'Semua User Unit',
                            'role'           => 'Role: ' . implode(', ', array_map(fn ($r) => match ($r) {
                                'pengisi_data_unit'    => 'Operator',
                                'penanggungjawab_unit' => 'Manajer',
                                default         => $r,
                            }, $data['roles'] ?? [])),
                            'admin_role'     => 'Admin',
                            default          => '-',
                        };
                    }),
                TextColumn::make('timing')
                    ->label('Jadwal')
                    ->formatStateUsing(function ($state) {
                        if (! $state) {
                            return 'Langsung';
                        }

                        $data = is_string($state) ? json_decode($state, true) : $state;

                        if (! is_array($data)) {
                            return 'Langsung';
                        }

                        $offset = (int) ($data['offset_days'] ?? 0);
                        $time   = $data['time'] ?? '08:00';

                        return $offset === 0
                            ? "Hari-H ({$time})"
                            : "H{$offset} sebelum deadline ({$time})";
                    }),
                IconColumn::make('is_active')->label('Aktif')->boolean(),
            ])
            ->emptyStateHeading('Belum ada aturan notifikasi')
            ->emptyStateDescription('Tambahkan aturan untuk menentukan kapan notifikasi dikirim ke unit.')
            ->emptyStateIcon('heroicon-o-bell-alert')
            ->emptyStateActions([
                \Filament\Actions\Action::make('create')
                    ->label('Tambah Aturan')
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
            'index'  => Pages\ListWaNotificationRules::route('/'),
            'create' => Pages\CreateWaNotificationRule::route('/create'),
            'edit'   => Pages\EditWaNotificationRule::route('/{record}/edit'),
        ];
    }
}
