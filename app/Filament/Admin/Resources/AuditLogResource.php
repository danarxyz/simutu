<?php

namespace App\Filament\Admin\Resources;

use App\Filament\Admin\Resources\AuditLogResource\Pages;
use App\Models\Book;
use App\Models\Setting;
use App\Models\User;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontFamily;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\Models\Activity;

class AuditLogResource extends Resource
{
    protected static ?string $model = Activity::class;

    protected static \BackedEnum|string|null $navigationIcon = 'heroicon-o-shield-check';

    protected static ?string $modelLabel = 'Log Aktivitas';

    protected static ?string $pluralModelLabel = 'Log Aktivitas';

    protected static \UnitEnum|string|null $navigationGroup = 'Sistem';

    protected static ?int $navigationSort = 90;

    private static array $modelLabels = [
        'App\Models\DailyInput' => 'Input Harian',
        'App\Models\SubmissionPeriod' => 'Periode Pengisian',
        'App\Models\RevisionRequest' => 'Permintaan Revisi',
        'App\Models\AtlRecord' => 'Tindak Lanjut (ATL)',
        'App\Models\PdsaRecord' => 'PDSA',
        'App\Models\Unit' => 'Unit',
        'App\Models\User' => 'Pengguna',
        'App\Models\Indicator' => 'Indikator',
        'App\Models\Book' => 'Buku Tahunan',
        'App\Models\BookIndicator' => 'Indikator Buku',
        'App\Models\IndicatorUnitMapping' => 'Pemetaan Indikator',
        'App\Models\Setting' => 'Pengaturan',
        'App\Models\Export' => 'Ekspor Dokumen',
        'App\Models\WaTemplate' => 'Template WA',
        'App\Models\WaNotificationRule' => 'Aturan Notifikasi WA',
        'App\Models\IndicatorValidation' => 'Validasi Indikator',
    ];

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with('causer');
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->hasRole('admin') ?? false;
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('created_at')
                    ->label('Waktu')
                    ->dateTime('d M Y H:i')
                    ->sortable()
                    ->timezone('Asia/Makassar'),

                TextColumn::make('causer.name')
                    ->label('Oleh')
                    ->state(fn (Activity $record): string => $record->causer?->name ?? 'Sistem')
                    ->description(fn (Activity $record): string => $record->causer?->nip ?? '')
                    ->searchable(query: fn (Builder $q, string $search) => $q->whereHasMorph('causer', [User::class], fn ($q) => $q->where('nip', 'like', "%{$search}%")
                        ->orWhere('name', 'like', "%{$search}%")
                    )
                    ),

                TextColumn::make('description')
                    ->label('Aksi')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'created' => 'success',
                        'updated' => 'warning',
                        'deleted' => 'danger',
                        'downloaded' => 'info',
                        'validation_submitted' => 'warning',
                        'validation_resubmitted' => 'warning',
                        'validation_approved' => 'success',
                        'validation_rejected' => 'danger',
                        'indicator_approved' => 'success',
                        'indicator_rejected' => 'danger',
                        'activated' => 'success',
                        'archived' => 'warning',
                        'copied' => 'info',
                        'indicator_added' => 'success',
                        'indicator_removed' => 'danger',
                        default => 'gray',
                    })
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'created' => 'Dibuat',
                        'updated' => 'Diubah',
                        'deleted' => 'Dihapus',
                        'downloaded' => 'Diunduh',
                        'validation_submitted' => 'Diajukan',
                        'validation_resubmitted' => 'Diajukan Ulang',
                        'validation_approved' => 'Dinyatakan Valid',
                        'validation_rejected' => 'Tidak Valid',
                        'indicator_approved' => 'Indikator Valid',
                        'indicator_rejected' => 'Indikator Ditolak',
                        'activated' => 'Diaktifkan',
                        'archived' => 'Diarsipkan',
                        'copied' => 'Disalin',
                        'indicator_added' => 'Indikator Ditambahkan',
                        'indicator_removed' => 'Indikator Dihapus',
                        default => ucfirst($state),
                    }),

                TextColumn::make('log_name')
                    ->label('Channel')
                    ->badge()
                    ->color(fn (?string $state): string => match ($state) {
                        'auth' => 'info',
                        'data' => 'success',
                        'master' => 'warning',
                        'user' => 'primary',
                        'config' => 'gray',
                        'export' => 'danger',
                        default => 'gray',
                    })
                    ->formatStateUsing(fn (?string $state): string => match ($state) {
                        'auth' => 'Auth',
                        'data' => 'Data',
                        'master' => 'Master',
                        'user' => 'Pengguna',
                        'config' => 'Config',
                        'export' => 'Ekspor',
                        default => $state ?? '—',
                    }),

                TextColumn::make('subject_type')
                    ->label('Objek')
                    ->state(fn (Activity $record): string => self::resolveSubjectLabel($record))
                    ->description(fn (Activity $record): string => $record->subject_id
                            ? (self::$modelLabels[$record->subject_type] ?? class_basename($record->subject_type ?? '')).' #'.$record->subject_id
                            : ''
                    ),
            ])
            ->defaultSort('created_at', 'desc')
            ->filtersTriggerAction(
                fn (Action $action) => $action
                    ->button()
                    ->label('Filter Log')
                    ->icon('heroicon-m-funnel')
            )
            ->filters([
                Filter::make('created_at')
                    ->form([
                        DatePicker::make('from')->label('Dari'),
                        DatePicker::make('until')->label('Sampai'),
                    ])
                    ->query(function (Builder $query, array $data) {
                        return $query
                            ->when($data['from'], fn ($q, $d) => $q->whereDate('created_at', '>=', $d))
                            ->when($data['until'], fn ($q, $d) => $q->whereDate('created_at', '<=', $d));
                    })
                    ->indicateUsing(function (array $data): array {
                        $indicators = [];
                        if ($data['from'] ?? null) {
                            $indicators[] = 'Dari: '.$data['from'];
                        }
                        if ($data['until'] ?? null) {
                            $indicators[] = 'Sampai: '.$data['until'];
                        }

                        return $indicators;
                    }),

                SelectFilter::make('description')
                    ->label('Aksi')
                    ->indicator('Aksi')
                    ->options([
                        'created' => 'Dibuat',
                        'updated' => 'Diubah',
                        'deleted' => 'Dihapus',
                        'downloaded' => 'Diunduh',
                        'validation_submitted' => 'Diajukan',
                        'validation_resubmitted' => 'Diajukan Ulang',
                        'validation_approved' => 'Dinyatakan Valid',
                        'validation_rejected' => 'Tidak Valid',
                        'indicator_approved' => 'Indikator Valid',
                        'indicator_rejected' => 'Indikator Ditolak',
                        'activated' => 'Diaktifkan',
                        'archived' => 'Diarsipkan',
                        'copied' => 'Disalin',
                        'indicator_added' => 'Indikator Ditambahkan',
                        'indicator_removed' => 'Indikator Dihapus',
                    ]),

                SelectFilter::make('subject_type')
                    ->label('Model')
                    ->indicator('Model')
                    ->options(self::$modelLabels),

                SelectFilter::make('causer_id')
                    ->label('Pengguna')
                    ->indicator('Pengguna')
                    ->searchable()
                    ->options(fn () => User::orderBy('name')
                        ->select('id', 'name', 'nip')
                        ->get()
                        ->mapWithKeys(fn (User $u) => [$u->id => "{$u->nip} — {$u->name}"])
                    ),

                SelectFilter::make('log_name')
                    ->label('Channel')
                    ->indicator('Channel')
                    ->options([
                        'auth' => 'Auth (login/logout)',
                        'data' => 'Data Operasional',
                        'master' => 'Data Master',
                        'user' => 'Manajemen Pengguna',
                        'config' => 'Konfigurasi',
                        'export' => 'Ekspor',
                    ]),

                Filter::make('book_year')
                    ->label('Tahun Buku')
                    ->form([
                        Select::make('year')
                            ->label('Tahun Buku')
                            ->options(fn () => Book::orderByDesc('year')->pluck('year', 'year')->toArray())
                            ->placeholder('Semua tahun'),
                    ])
                    ->query(fn (Builder $q, array $data) => $q->when($data['year'] ?? null, fn ($q, $year) => $q->where('subject_type', Book::class)
                        ->whereIn('subject_id', Book::where('year', $year)->pluck('id'))
                    )
                    )
                    ->indicateUsing(fn (array $data): ?string => isset($data['year']) && $data['year'] ? 'Buku '.$data['year'] : null
                    ),

                Filter::make('batch_uuid')
                    ->label('Correlation ID')
                    ->form([
                        TextInput::make('batch_uuid')
                            ->label('Correlation ID (Batch UUID)')
                            ->placeholder('Tempel UUID batch di sini'),
                    ])
                    ->query(fn (Builder $q, array $data) => $q->when($data['batch_uuid'] ?? null, fn ($q, $uuid) => $q->where('batch_uuid', $uuid))
                    )
                    ->indicateUsing(fn (array $data): ?string => isset($data['batch_uuid']) && $data['batch_uuid']
                            ? 'Batch: '.substr($data['batch_uuid'], 0, 8).'...'
                            : null
                    ),
            ])
            ->emptyStateHeading('Belum ada log aktivitas')
            ->emptyStateDescription('Log akan muncul setelah ada aksi pengguna di sistem.')
            ->emptyStateIcon('heroicon-o-shield-check')
            ->recordActions([ViewAction::make()])
            ->toolbarActions([]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Informasi Aksi')
                ->columns(2)
                ->schema([
                    TextEntry::make('created_at')
                        ->label('Waktu')
                        ->dateTime('d M Y H:i:s')
                        ->timezone('Asia/Makassar'),

                    TextEntry::make('description')
                        ->label('Aksi')
                        ->badge()
                        ->color(fn (string $state): string => match ($state) {
                            'created' => 'success',
                            'updated' => 'warning',
                            'deleted' => 'danger',
                            'downloaded' => 'info',
                            'validation_submitted' => 'warning',
                            'validation_resubmitted' => 'warning',
                            'validation_approved' => 'success',
                            'validation_rejected' => 'danger',
                            'indicator_approved' => 'success',
                            'indicator_rejected' => 'danger',
                            'activated' => 'success',
                            'archived' => 'warning',
                            'copied' => 'info',
                            'indicator_added' => 'success',
                            'indicator_removed' => 'danger',
                            default => 'gray',
                        })
                        ->formatStateUsing(fn (string $state): string => match ($state) {
                            'created' => 'Dibuat',
                            'updated' => 'Diubah',
                            'deleted' => 'Dihapus',
                            'downloaded' => 'Diunduh',
                            'validation_submitted' => 'Diajukan',
                            'validation_resubmitted' => 'Diajukan Ulang',
                            'validation_approved' => 'Dinyatakan Valid',
                            'validation_rejected' => 'Tidak Valid',
                            'indicator_approved' => 'Indikator Valid',
                            'indicator_rejected' => 'Indikator Ditolak',
                            'activated' => 'Diaktifkan',
                            'archived' => 'Diarsipkan',
                            'copied' => 'Disalin',
                            'indicator_added' => 'Indikator Ditambahkan',
                            'indicator_removed' => 'Indikator Dihapus',
                            default => ucfirst($state),
                        }),

                    TextEntry::make('causer_label')
                        ->label('Oleh')
                        ->state(fn (Activity $record): string => self::causerLabel($record)),

                    TextEntry::make('subject_type')
                        ->label('Model')
                        ->placeholder('—')
                        ->formatStateUsing(fn (?string $state): string => $state ? (self::$modelLabels[$state] ?? class_basename($state)) : '—'),

                    TextEntry::make('subject_id')
                        ->label('ID Record')
                        ->placeholder('—'),

                    TextEntry::make('log_name')
                        ->label('Log Channel')
                        ->badge()
                        ->color(fn (?string $state): string => match ($state) {
                            'auth' => 'info',
                            'data' => 'success',
                            'master' => 'warning',
                            'user' => 'primary',
                            'config' => 'gray',
                            'export' => 'danger',
                            default => 'gray',
                        })
                        ->formatStateUsing(fn (?string $state): string => match ($state) {
                            'auth' => 'Auth',
                            'data' => 'Data Operasional',
                            'master' => 'Data Master',
                            'user' => 'Pengguna',
                            'config' => 'Konfigurasi',
                            'export' => 'Ekspor',
                            default => $state ?? 'default',
                        }),
                ]),

            Section::make('Penelusuran Batch')
                ->description('Gunakan Correlation ID untuk melihat semua perubahan yang terjadi dalam satu operasi yang sama.')
                ->icon('heroicon-o-link')
                ->schema([
                    TextEntry::make('batch_uuid')
                        ->label('Correlation ID')
                        ->placeholder('Tidak ada (operasi tunggal)')
                        ->fontFamily(FontFamily::Mono)
                        ->copyable()
                        ->copyMessage('Correlation ID disalin')
                        ->hintIcon('heroicon-o-information-circle')
                        ->hintIconTooltip('Salin ID ini, lalu gunakan filter "Correlation ID" di halaman daftar log untuk melihat seluruh rangkaian operasi ini.')
                        ->columnSpanFull(),
                ])
                ->visible(fn (Activity $record): bool => filled($record->batch_uuid))
                ->collapsible(),

            Section::make('Konteks Sesi')
                ->columns(2)
                ->schema([
                    TextEntry::make('properties.ip')
                        ->label('IP Address')
                        ->placeholder('—'),

                    TextEntry::make('properties.user_agent')
                        ->label('User Agent')
                        ->placeholder('—')
                        ->columnSpanFull()
                        ->words(20),

                    TextEntry::make('properties.causer_roles')
                        ->label('Role saat Aksi')
                        ->badge()
                        ->state(fn (Activity $record): array => $record->properties->get('causer_roles', [])),
                ]),

            Section::make('Konteks Operasional')
                ->schema([
                    TextEntry::make('properties.change_reason')
                        ->label('Alasan Perubahan')
                        ->placeholder('Tidak dicatat')
                        ->columnSpanFull()
                        ->visible(fn (Activity $record): bool => filled($record->properties->get('change_reason'))),

                    TextEntry::make('properties.context_notes')
                        ->label('Catatan Operasional')
                        ->placeholder('Tidak dicatat')
                        ->columnSpanFull()
                        ->visible(fn (Activity $record): bool => filled($record->properties->get('context_notes'))),

                    TextEntry::make('properties.admin_note')
                        ->label('Catatan Admin')
                        ->placeholder('Tidak dicatat')
                        ->columnSpanFull()
                        ->visible(fn (Activity $record): bool => filled($record->properties->get('admin_note'))),
                ])
                ->visible(fn (Activity $record): bool => $record->properties->has('change_reason')
                    || $record->properties->has('context_notes')
                    || $record->properties->has('admin_note')
                ),

            Section::make('Perubahan Data')
                ->schema([
                    TextEntry::make('diff')
                        ->label('')
                        ->hiddenLabel()
                        ->columnSpanFull()
                        ->html()
                        ->state(fn (Activity $record): string => self::renderDiff($record)),
                ]),
        ]);
    }

    private static function resolveSubjectLabel(Activity $record): string
    {
        if ($label = $record->properties->get('subject_label')) {
            return $label;
        }

        if ($record->subject_type === Setting::class && $record->subject_id) {
            static $settings = null;
            $settings ??= Setting::all()->keyBy('id');

            return $settings->get($record->subject_id)?->description
                ?? (self::$modelLabels[$record->subject_type] ?? '—');
        }

        return self::$modelLabels[$record->subject_type]
            ?? ($record->subject_type ? class_basename($record->subject_type) : '—');
    }

    private static function causerLabel(Activity $record): string
    {
        $causer = $record->causer;
        if (! $causer) {
            return 'Sistem';
        }

        $nip = $causer->nip ?? '—';
        $name = $causer->name ?? '—';

        return "{$nip} — {$name}";
    }

    private static function renderDiff(Activity $record): string
    {
        $attributes = $record->properties->get('attributes', []);
        $old = $record->properties->get('old', []);

        if (empty($attributes) && empty($old)) {
            return '<p class="text-sm text-gray-500 dark:text-gray-400">Tidak ada perubahan data tercatat.</p>';
        }

        $keys = array_unique(array_merge(array_keys($attributes), array_keys($old)));
        $skipped = ['ip', 'user_agent', 'causer_roles'];
        sort($keys);

        $rows = '';
        foreach ($keys as $key) {
            if (in_array($key, $skipped)) {
                continue;
            }

            $oldVal = array_key_exists($key, $old) ? self::formatDiffValue($old[$key]) : null;
            $newVal = array_key_exists($key, $attributes) ? self::formatDiffValue($attributes[$key]) : null;

            // Context-only field (present in attributes but not in old) — show neutral, not as "added"
            if ($oldVal === null && $newVal !== null && ! array_key_exists($key, $old)) {
                $rows .= '<tr class="border-b border-gray-100 dark:border-gray-700">'
                    .'<td class="py-2 pr-6 font-mono text-xs text-gray-400 dark:text-gray-500 whitespace-nowrap align-top italic">'.e($key).'</td>'
                    .'<td class="py-2 text-sm text-gray-500 dark:text-gray-400">'.e($newVal).'</td>'
                    .'</tr>';

                continue;
            }

            $oldHtml = $oldVal !== null ? '<span class="text-red-600 dark:text-red-400">'.e($oldVal).'</span>' : '';
            $newHtml = $newVal !== null ? '<span class="text-green-600 dark:text-green-400">'.e($newVal).'</span>' : '';
            $arrow = ($oldVal !== null && $newVal !== null) ? ' <span class="text-gray-400 mx-1">→</span> ' : '';

            $rows .= '<tr class="border-b border-gray-100 dark:border-gray-700">'
                .'<td class="py-2 pr-6 font-mono text-xs text-gray-500 dark:text-gray-400 whitespace-nowrap align-top">'.e($key).'</td>'
                .'<td class="py-2 text-sm">'.$oldHtml.$arrow.$newHtml.'</td>'
                .'</tr>';
        }

        if (! $rows) {
            return '<p class="text-sm text-gray-500 dark:text-gray-400">Tidak ada perubahan data tercatat.</p>';
        }

        return '<table class="w-full text-left border-collapse"><tbody>'.$rows.'</tbody></table>';
    }

    private static function formatDiffValue(mixed $value): string
    {
        if ($value === null) {
            return '—';
        }

        if (is_array($value)) {
            return json_encode($value, JSON_UNESCAPED_UNICODE);
        }

        $str = (string) $value;

        // Format ISO 8601 datetime to WITA for readability
        if (preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}/', $str)) {
            try {
                return Carbon::parse($str)->timezone('Asia/Makassar')->format('d M Y H:i:s');
            } catch (\Throwable) {
                return $str;
            }
        }

        return $str;
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListAuditLogs::route('/'),
            'view' => Pages\ViewAuditLog::route('/{record}'),
        ];
    }
}
