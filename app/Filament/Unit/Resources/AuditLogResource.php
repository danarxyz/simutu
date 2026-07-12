<?php

namespace App\Filament\Unit\Resources;

use App\Filament\Unit\Resources\AuditLogResource\Pages;
use App\Models\AtlRecord;
use App\Models\DailyInput;
use App\Models\PdsaRecord;
use App\Models\RevisionRequest;
use App\Models\SubmissionPeriod;
use App\Models\User;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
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
    ];

    public static function canAccess(): bool
    {
        $user = Auth::user();

        return $user instanceof User && $user->hasRole('penanggungjawab_unit');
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

    public static function getEloquentQuery(): Builder
    {
        // Subquery — no PHP-side ID loading, fully SQL
        $unitIds = DB::table('unit_user')
            ->where('user_id', Auth::id())
            ->select('unit_id');

        return parent::getEloquentQuery()->where(function (Builder $q) use ($unitIds) {
            $q->orWhere(function (Builder $q) use ($unitIds) {
                $q->where('subject_type', DailyInput::class)
                    ->whereIn('subject_id', DailyInput::withoutGlobalScopes()
                        ->whereHas('mapping', fn ($q) => $q->whereIn('unit_id', $unitIds))
                        ->select('id'));
            })->orWhere(function (Builder $q) use ($unitIds) {
                $q->where('subject_type', SubmissionPeriod::class)
                    ->whereIn('subject_id', SubmissionPeriod::withoutGlobalScopes()
                        ->whereIn('unit_id', $unitIds)
                        ->select('id'));
            })->orWhere(function (Builder $q) use ($unitIds) {
                $q->where('subject_type', RevisionRequest::class)
                    ->whereIn('subject_id', RevisionRequest::withoutGlobalScopes()
                        ->whereHas('submissionPeriod', fn ($q) => $q->whereIn('unit_id', $unitIds))
                        ->select('id'));
            })->orWhere(function (Builder $q) use ($unitIds) {
                $q->where('subject_type', AtlRecord::class)
                    ->whereIn('subject_id', AtlRecord::withoutGlobalScopes()
                        ->whereHas('mapping', fn ($q) => $q->whereIn('unit_id', $unitIds))
                        ->select('id'));
            })->orWhere(function (Builder $q) use ($unitIds) {
                $q->where('subject_type', PdsaRecord::class)
                    ->whereIn('subject_id', PdsaRecord::withoutGlobalScopes()
                        ->whereHas('mapping', fn ($q) => $q->whereIn('unit_id', $unitIds))
                        ->select('id'));
            });
        });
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
                    ->description(fn (Activity $record): string => $record->causer?->nip ?? ''),

                TextColumn::make('description')
                    ->label('Aksi')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'created' => 'success',
                        'updated' => 'warning',
                        'deleted' => 'danger',
                        default => 'gray',
                    })
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'created' => 'Dibuat',
                        'updated' => 'Diubah',
                        'deleted' => 'Dihapus',
                        default => ucfirst($state),
                    }),

                TextColumn::make('subject_type')
                    ->label('Model')
                    ->formatStateUsing(fn (?string $state): string => self::$modelLabels[$state] ?? ($state ? class_basename($state) : '—')),

                TextColumn::make('subject_id')
                    ->label('ID Record')
                    ->placeholder('—'),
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
                    ]),

                SelectFilter::make('subject_type')
                    ->label('Model')
                    ->indicator('Model')
                    ->options(self::$modelLabels),
            ])
            ->emptyStateHeading('Belum ada log aktivitas')
            ->emptyStateDescription('Log akan muncul setelah ada aksi di unit ini.')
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
                            default => 'gray',
                        })
                        ->formatStateUsing(fn (string $state): string => match ($state) {
                            'created' => 'Dibuat',
                            'updated' => 'Diubah',
                            'deleted' => 'Dihapus',
                            default => ucfirst($state),
                        }),

                    TextEntry::make('causer_label')
                        ->label('Oleh')
                        ->state(fn (Activity $record): string => self::causerLabel($record)),

                    TextEntry::make('subject_type')
                        ->label('Model')
                        ->formatStateUsing(fn (?string $state): string => self::$modelLabels[$state] ?? ($state ? class_basename($state) : '—')),

                    TextEntry::make('subject_id')
                        ->label('ID Record')
                        ->placeholder('—'),
                ]),

            Section::make('Konteks Sesi')
                ->columns(2)
                ->schema([
                    TextEntry::make('properties.ip')
                        ->label('IP Address')
                        ->placeholder('—'),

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

            $oldHtml = $oldVal !== null ? '<span class="text-red-600 dark:text-red-400">'.e($oldVal).'</span>' : '';
            $newHtml = $newVal !== null ? '<span class="text-green-600 dark:text-green-400">'.e($newVal).'</span>' : '';
            $arrow = ($oldVal !== null && $newVal !== null) ? ' <span class="text-gray-400 mx-1">→</span> ' : '';

            $rows .= '<tr class="border-b border-gray-100 dark:border-gray-700">'
                .'<td class="py-2 pr-6 font-mono text-xs text-gray-500 dark:text-gray-400 whitespace-nowrap align-top">'.e(self::diffFieldLabel($key)).'</td>'
                .'<td class="py-2 text-sm">'.$oldHtml.$arrow.$newHtml.'</td>'
                .'</tr>';
        }

        if (! $rows) {
            return '<p class="text-sm text-gray-500 dark:text-gray-400">Tidak ada perubahan data tercatat.</p>';
        }

        return '<table class="w-full text-left border-collapse"><tbody>'.$rows.'</tbody></table>';
    }

    private static function diffFieldLabel(string $key): string
    {
        return [
            'numerator_value' => 'Pembilang',
            'denominator_value' => 'Penyebut',
            'mapping_id' => 'Indikator',
            'entered_by' => 'Diinput oleh',
            'input_date' => 'Tanggal input',
            'status' => 'Status',
            'note' => 'Catatan',
        ][$key] ?? str($key)->replace('_', ' ')->title()->toString();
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
