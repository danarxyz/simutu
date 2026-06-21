<?php

namespace App\Filament\Admin\Resources;

use App\Enums\WaEventType;
use App\Filament\Admin\Concerns\ManajemenReadonly;
use App\Filament\Admin\Resources\WaNotificationRuleResource\Pages;
use App\Models\WaNotificationRule;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Flex;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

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

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with('template');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Flex::make([
                // Kolom kiri: konfigurasi aturan
                Section::make('Konfigurasi')->grow()->schema([
                    Select::make('event_type')
                        ->label('Jenis Event')
                        ->options(function () {
                            $counts = WaNotificationRule::query()
                                ->join('wa_templates', 'wa_notification_rules.wa_template_id', '=', 'wa_templates.id')
                                ->selectRaw('wa_templates.event_type, count(*) as total')
                                ->groupBy('wa_templates.event_type')
                                ->pluck('total', 'wa_templates.event_type');

                            $groups = [
                                'scheduled' => 'Terjadwal (Cron)',
                                'automatic' => 'Otomatis (Event Sistem)',
                                'manual' => 'Manual',
                            ];

                            $result = [];
                            foreach ($groups as $mode => $groupLabel) {
                                $items = collect(WaEventType::cases())
                                    ->filter(fn ($e) => $e->mode() === $mode)
                                    ->mapWithKeys(function ($e) use ($counts) {
                                        $count = $counts[$e->value] ?? 0;
                                        $suffix = $count > 0 ? " ({$count} aturan)" : ' (belum ada)';

                                        return [$e->value => $e->label().$suffix];
                                    });

                                if ($items->isNotEmpty()) {
                                    $result[$groupLabel] = $items->all();
                                }
                            }

                            return $result;
                        })
                        ->required()
                        ->searchable()
                        ->live()
                        ->dehydrated(false)
                        ->afterStateHydrated(fn ($component, $record) => $component->state($record?->template?->event_type?->value)
                        )
                        ->afterStateUpdated(function ($state, $set) {
                            if ($state) {
                                $set('body', WaEventType::from($state)->exampleBody());
                            }
                        })
                        ->helperText(fn ($state) => filled($state)
                            ? WaEventType::from($state)->description()
                            : 'Pilih kapan pesan ini dikirim.'
                        ),

                    Toggle::make('is_active')
                        ->label('Notifikasi WhatsApp aktif')
                        ->helperText('Matikan jika ingin menghentikan pengiriman pesan ini sementara.')
                        ->default(true),

                    Section::make('Penerima')->schema([
                        Select::make('recipients_type')
                            ->label('Jenis Penerima')
                            ->options([
                                'pic' => 'PIC Unit',
                                'all_unit_users' => 'Semua User Unit',
                                'admin_role' => 'Admin',
                                'role' => 'Pilih role spesifik...',
                            ])
                            ->default('pic')
                            ->required()
                            ->live()
                            ->dehydrated(false)
                            ->afterStateHydrated(fn ($component, $record) => $component->state($record?->recipients['type'] ?? 'pic')
                            ),

                        CheckboxList::make('recipients_roles')
                            ->label('Role Penerima')
                            ->options([
                                'unit_operator' => 'Operator Unit',
                                'unit_manager' => 'Manajer Unit',
                            ])
                            ->dehydrated(false)
                            ->visible(fn ($get) => $get('recipients_type') === 'role')
                            ->afterStateHydrated(fn ($component, $record) => $component->state($record?->recipients['roles'] ?? [])
                            ),
                    ])->compact(),

                    Section::make('Jadwal Pengiriman')
                        ->visible(fn ($get) => $get('event_type') === WaEventType::GracePeriodReminder->value)
                        ->schema([
                            TextInput::make('timing_offset_days')
                                ->label('Hari Sebelum Deadline')
                                ->helperText(fn ($state): string => filled($state) && (int) $state > 0
                                    ? "Pesan dikirim {$state} hari sebelum deadline pengisian."
                                    : 'Isi angka hari sebelum deadline — contoh: 3 untuk H-3.'
                                )
                                ->prefix('H-')
                                ->numeric()
                                ->minValue(0)
                                ->nullable()
                                ->live(debounce: 500)
                                ->dehydrated(false)
                                ->afterStateHydrated(fn ($component, $record) => $component->state(
                                    isset($record?->timing['offset_days'])
                                        ? abs((int) $record->timing['offset_days'])
                                        : null
                                )
                                ),

                            TimePicker::make('timing_time')
                                ->label('Jam Pengiriman')
                                ->default('08:00')
                                ->nullable()
                                ->dehydrated(false)
                                ->afterStateHydrated(fn ($component, $record) => $component->state($record?->timing['time'] ?? '08:00')
                                ),
                        ])->compact(),

                    Section::make('Kondisi')
                        ->visible(fn ($get) => $get('event_type') === WaEventType::GracePeriodReminder->value)
                        ->schema([
                            Toggle::make('conditions_only_incomplete')
                                ->label('Hanya Unit yang Belum Lengkap Input')
                                ->dehydrated(false)
                                ->afterStateHydrated(fn ($component, $record) => $component->state($record?->conditions['only_incomplete'] ?? false)
                                ),
                        ])->compact(),

                    Callout::make('Pesan dikirim langsung saat event ini terjadi — tidak bisa dijadwalkan.')
                        ->info()
                        ->visible(fn ($get) => filled($get('event_type'))
                            && $get('event_type') !== WaEventType::GracePeriodReminder->value
                        ),
                ]),

                // Kolom kanan: isi pesan
                Section::make('Isi Pesan')
                    ->grow()
                    ->schema([
                        Placeholder::make('body_placeholder')
                            ->hiddenLabel()
                            ->content('Pilih jenis event terlebih dahulu untuk mengisi pesan.')
                            ->visible(fn ($get) => ! filled($get('event_type'))),

                        View::make('filament.schemas.wa-body-editor')
                            ->visible(fn ($get) => filled($get('event_type')))
                            ->viewData(function ($get) {
                                $eventVal = $get('event_type');
                                $vars = [];

                                if ($eventVal) {
                                    foreach (WaEventType::from($eventVal)->varExamples() as $var => $meta) {
                                        $vars[] = ['key' => $var, 'label' => $meta[0], 'example' => $meta[1]];
                                    }
                                }

                                return ['eventType' => $eventVal, 'vars' => $vars];
                            }),

                        Textarea::make('body')
                            ->hiddenLabel()
                            ->required()
                            ->live(debounce: 400)
                            ->dehydrated(false)
                            ->afterStateHydrated(fn ($component, $record) => $component->state($record?->template?->body)
                            )
                            ->visible(fn ($get) => filled($get('event_type')))
                            ->extraAttributes(['class' => 'hidden']),

                        View::make('filament.schemas.wa-body-preview')
                            ->visible(fn ($get) => filled($get('event_type')))
                            ->viewData(function ($get) {
                                $body = $get('body');
                                $eventVal = $get('event_type');
                                $preview = '';

                                if ($body && $eventVal) {
                                    $event = WaEventType::from($eventVal);
                                    $examples = collect($event->varExamples())->map(fn ($m) => $m[1])->all();
                                    $preview = e($body);

                                    foreach ($examples as $var => $val) {
                                        $preview = str_replace('{{'.$var.'}}', '<span class="text-primary-700 font-medium">'.e($val).'</span>', $preview);
                                    }

                                    $preview = preg_replace('/\*([^*\n]+)\*/', '<strong>$1</strong>', $preview);
                                    $preview = preg_replace('/_([^_\n]+)_/', '<em>$1</em>', $preview);
                                    $preview = preg_replace('/~([^~\n]+)~/', '<del>$1</del>', $preview);
                                }

                                return ['body' => $body, 'eventType' => $eventVal, 'preview' => $preview];
                            }),
                    ]),
            ])->from('lg')->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('event_label')
                    ->label('Jenis Event')
                    ->getStateUsing(fn (WaNotificationRule $r): string => $r->template?->event_type?->label() ?? '—')
                    ->searchable(query: fn ($query, $search) => $query->whereHas('template', fn ($q) => $q->where('event_type', 'like', "%{$search}%"))),
                TextColumn::make('penerima')
                    ->label('Penerima')
                    ->getStateUsing(function (WaNotificationRule $r): string {
                        $data = $r->recipients;
                        if (! is_array($data)) {
                            return '—';
                        }

                        return match ($data['type'] ?? '') {
                            'pic' => 'PIC Unit',
                            'all_unit_users' => 'Semua User Unit',
                            'admin_role' => 'Admin',
                            'role' => implode(', ', array_map(fn ($role) => match ($role) {
                                'unit_operator' => 'Operator',
                                'unit_manager' => 'Manajer',
                                default => $role,
                            }, $data['roles'] ?? [])),
                            default => '—',
                        };
                    }),
                TextColumn::make('mode')
                    ->label('Mode')
                    ->getStateUsing(fn (WaNotificationRule $r): string => match ($r->template?->event_type?->mode()) {
                        'scheduled' => 'Terjadwal',
                        'manual' => 'Manual',
                        default => 'Otomatis',
                    })
                    ->badge()
                    ->color(fn (WaNotificationRule $r): string => match ($r->template?->event_type?->mode()) {
                        'scheduled' => 'warning',
                        'manual' => 'info',
                        default => 'gray',
                    })
                    ->tooltip(fn (WaNotificationRule $r): string => match ($r->template?->event_type?->mode()) {
                        'scheduled' => 'Dikirim otomatis sesuai jadwal yang dikonfigurasi — misalnya 3 hari sebelum deadline.',
                        'manual' => 'Hanya dikirim saat admin menekan tombol kirim secara manual dari halaman Monitoring.',
                        default => 'Dikirim otomatis saat peristiwa ini terjadi di sistem — tanpa perlu tindakan apapun.',
                    }),
                TextColumn::make('jadwal')
                    ->label('Jadwal')
                    ->getStateUsing(function (WaNotificationRule $r): string {
                        $data = $r->timing;
                        if (! is_array($data)) {
                            return 'Langsung';
                        }

                        $offset = (int) ($data['offset_days'] ?? 0);
                        $time = $data['time'] ?? '08:00';

                        return $offset === 0 ? "Hari-H · {$time}" : 'H-'.abs($offset)." · {$time}";
                    })
                    ->badge()
                    ->color(fn (WaNotificationRule $r): string => is_array($r->timing) ? 'warning' : 'gray')
                    ->tooltip(fn (WaNotificationRule $r): string => is_array($r->timing)
                        ? 'Pesan dijadwalkan '.('H-'.abs((int) ($r->timing['offset_days'] ?? 0))).' sebelum deadline, dikirim pukul '.($r->timing['time'] ?? '08:00').'.'
                        : 'Pesan langsung dikirim begitu peristiwa ini terjadi — tidak ada jeda.'
                    ),
                IconColumn::make('is_active')->label('Aktif')->boolean(),
            ])
            ->emptyStateHeading('Belum ada aturan notifikasi')
            ->emptyStateDescription('Tambahkan aturan untuk mengaktifkan pengiriman pesan WhatsApp otomatis.')
            ->emptyStateIcon('heroicon-o-bell-alert')
            ->emptyStateActions([
                Action::make('create')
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
            'index' => Pages\ListWaNotificationRules::route('/'),
            'create' => Pages\CreateWaNotificationRule::route('/create'),
            'edit' => Pages\EditWaNotificationRule::route('/{record}/edit'),
        ];
    }
}
