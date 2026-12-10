<?php

namespace App\Filament\Admin\Pages;

use App\Enums\ExportStatus;
use App\Jobs\AssembleKamusRsPdfJob;
use App\Jobs\ExportKamusPdfJob;
use App\Jobs\ExportLaporanExcelJob;
use App\Jobs\ExportLaporanPdfJob;
use App\Jobs\ExportPdsaPdfJob;
use App\Models\Export;
use App\Models\ExportSignature;
use App\Models\User;
use App\Services\ExportCreationService;
use App\Services\SignatureSigningService;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\HtmlString;

class ExportHistory extends Page implements HasTable
{
    use InteractsWithTable;

    protected static \BackedEnum|string|null $navigationIcon = 'heroicon-o-document-arrow-down';

    protected static ?string $navigationLabel = 'Riwayat Ekspor';

    protected static ?string $title = 'Riwayat Ekspor';

    protected static \UnitEnum|string|null $navigationGroup = 'Ekspor & TTD';

    protected static ?int $navigationSort = 1;

    protected string $view = 'filament.admin.pages.export-history';

    public array $trackedProcessingIds = [];

    public function mount(): void
    {
        $this->trackedProcessingIds = $this->activeExportIds();
    }

    /**
     * Export yang masih dikerjakan worker. Selama daftar ini kosong, halaman tidak polling.
     */
    private function activeExportIds(): array
    {
        return Export::whereIn('status', [ExportStatus::Processing, ExportStatus::Rendering])
            ->pluck('id')
            ->toArray();
    }

    private static function buildPeriodeLabel(Export $record): string
    {
        return $record->getPeriodeLabel();
    }

    public function polling(): void
    {
        $nowProcessing = $this->activeExportIds();
        $completed = array_diff($this->trackedProcessingIds, $nowProcessing);

        foreach ($completed as $id) {
            $export = Export::find($id);
            if ($export && $export->status === ExportStatus::Ready) {
                Notification::make()->title('Export selesai')->body('Dokumen siap diunduh.')->duration(3000)->success()->send();
            } elseif ($export && $export->status === ExportStatus::Signed) {
                Notification::make()->title('Dokumen ditandatangani')->body('PDF telah diperbarui dengan tanda tangan.')->duration(3000)->success()->send();
            } elseif ($export && $export->status === ExportStatus::Failed) {
                Notification::make()
                    ->title('Export gagal diproses')
                    ->body('Terjadi kesalahan saat memproses export. Coba lagi atau hubungi admin jika berlanjut.')
                    ->persistent()->danger()->send();
            }
        }

        $this->trackedProcessingIds = $nowProcessing;
    }

    public static function canAccess(): bool
    {
        /** @var User|null $user */
        $user = Auth::user();

        return $user?->hasAnyRole(['admin', 'manajemen']) ?? false;
    }

    public function table(Table $table): Table
    {
        /** @var User|null $user */
        $user = Auth::user();

        $query = $user && $user->hasRole('manajemen') && ! $user->hasRole('admin')
            ? Export::query()->whereHas('signatures', fn ($q) => $q->where('user_id', $user->id))
            : Export::query();

        return $table
            ->query($query->with(['user', 'signatures'])->latest())
            ->columns([
                TextColumn::make('type')
                    ->label('Dokumen')
                    ->description(function (Export $record): string {
                        $layer = $record->filters['layer_filter'] ?? null;
                        $jenis = match (true) {
                            $record->type === 'kamus_rs' => 'Kamus RS',
                            $record->type === 'kamus_unit' => 'Kamus Unit',
                            str_contains($record->type, 'unit') => 'Laporan Unit',
                            str_contains($record->type, 'rs') => match ($layer) {
                                'prioritas_rs' => 'Laporan IMP-RS',
                                'prioritas_unit' => 'Laporan IMP-Unit',
                                default => 'Laporan INM',
                            },
                            $record->type === 'pdsa_pdf' => 'PDSA',
                            default => $record->type,
                        };
                        $format = in_array($record->type, ['kamus_rs', 'kamus_unit']) || str_ends_with($record->type, '_pdf') ? 'PDF' : 'Excel';

                        return "{$jenis} · {$format}";
                    })
                    ->state(fn (Export $record) => self::buildPeriodeLabel($record))
                    ->sortable(),

                TextColumn::make('user.name')
                    ->label('Dibuat Oleh')
                    ->description(fn (Export $record) => $record->created_at->format('d/m/Y H:i'))
                    ->searchable()
                    ->sortable(),

                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn (ExportStatus $state): string => $state->getLabel())
                    ->icon(fn (ExportStatus $state): ?string => match ($state) {
                        ExportStatus::Processing => 'heroicon-o-arrow-path',
                        ExportStatus::Rendering => 'heroicon-o-arrow-path',
                        ExportStatus::Ready => 'heroicon-o-check-circle',
                        ExportStatus::Signed => 'heroicon-o-check-badge',
                        ExportStatus::Failed => 'heroicon-o-x-circle',
                        ExportStatus::Expired => 'heroicon-o-clock',
                        ExportStatus::Superseded => 'heroicon-o-archive-box',
                        default => null,
                    })
                    ->color(fn (ExportStatus $state): string => $state->getColor())
                    ->sortable(),

                TextColumn::make('ttd_progress')
                    ->label('TTD')
                    ->badge()
                    ->state(function (Export $record): string {
                        $total = $record->signatures->count();
                        if ($total === 0) {
                            return '-';
                        }
                        $signed = $record->signatures->whereNotNull('signed_at')->count();

                        return "{$signed}/{$total}";
                    })
                    ->color(function (Export $record): string {
                        $total = $record->signatures->count();
                        if ($total === 0) {
                            return 'gray';
                        }
                        $signed = $record->signatures->whereNotNull('signed_at')->count();

                        return $signed === $total ? 'success' : 'warning';
                    })
                    ->tooltip(function (Export $record): HtmlString {
                        if ($record->signatures->count() === 0) {
                            return new HtmlString('<span>Belum ada penanda tangan</span>');
                        }
                        $rows = $record->signatures->map(function ($s) {
                            $done = $s->signed_at !== null;
                            $icon = $done ? '✓' : '○';
                            $color = $done ? '#16a34a' : '#9ca3af';
                            $name = e($s->label_jabatan);

                            return "<div style=\"color:{$color}\">{$icon} {$name}</div>";
                        })->join('');

                        return new HtmlString($rows);
                    }),

                TextColumn::make('expires_at')
                    ->label('Kadaluarsa')
                    ->dateTime('d/m/Y')
                    ->placeholder('—')
                    ->color(fn (Export $record) => $record?->expires_at?->isPast() ? 'danger' : null),

                IconColumn::make('data_hash')
                    ->label('Aman')
                    ->state(fn (Export $record): bool => (bool) $record->data_hash)
                    ->boolean()
                    ->trueIcon('heroicon-o-shield-check')
                    ->falseIcon('heroicon-o-minus-circle')
                    ->trueColor('success')
                    ->falseColor('gray')
                    ->tooltip(fn (Export $record): string => $record->data_hash
                        ? 'Integritas data terverifikasi'
                        : 'Laporan lama, belum memiliki sidik jari data'
                    )
                    ->searchable(false)
                    ->sortable(false),
            ])
            ->filtersTriggerAction(
                fn (Action $action) => $action
                    ->button()
                    ->label('Filter Status')
                    ->icon('heroicon-m-funnel')
            )
            ->filters([
                TernaryFilter::make('show_superseded')
                    ->label('Tampilkan yang Digantikan')
                    ->placeholder('Sembunyikan')
                    ->trueLabel('Tampilkan')
                    ->falseLabel('Hanya yang Digantikan')
                    ->queries(
                        true: fn ($q) => $q,
                        false: fn ($q) => $q->where('status', 'superseded'),
                        blank: fn ($q) => $q->where('status', '!=', 'superseded'),
                    ),

                SelectFilter::make('status')
                    ->label('Status')
                    ->indicator('Status')
                    ->options([
                        'processing' => 'Diproses',
                        'ready' => 'Siap Unduh',
                        'signed' => 'Ditandatangani',
                        'failed' => 'Gagal',
                        'expired' => 'Kadaluarsa',
                        'superseded' => 'Digantikan',
                    ]),
            ])
            ->actionsColumnLabel('Aksi')
            ->actionsAlignment('start')
            ->recordActions([
                Action::make('preview')
                    ->label(function (Export $record): string {
                        $hasPending = $record->signatures
                            ->whereNull('signed_at')
                            ->isNotEmpty();

                        return $hasPending ? 'Tanda Tangani' : 'Lihat Dokumen';
                    })
                    ->icon(function (Export $record): string {
                        $hasPending = $record->signatures
                            ->whereNull('signed_at')
                            ->isNotEmpty();

                        return $hasPending ? 'heroicon-o-pencil-square' : 'heroicon-o-eye';
                    })
                    ->color('gray')
                    ->url(fn (Export $record) => route('exports.view', $record))
                    ->visible(fn (Export $record) => in_array($record->status, [ExportStatus::Ready, ExportStatus::Signed])
                        && str_ends_with($record->type, '_pdf')),

                Action::make('download')
                    ->label('Unduh')
                    ->icon('heroicon-o-arrow-down-tray')
                    ->url(fn (Export $record) => route('exports.download', $record))
                    ->openUrlInNewTab()
                    ->visible(fn (Export $record) => in_array($record->status, [ExportStatus::Ready, ExportStatus::Signed])),

                Action::make('assignSigners')
                    ->label('Atur Penanda Tangan')
                    ->icon('heroicon-o-user-plus')
                    ->color('gray')
                    ->modalHeading('Override Penanda Tangan Dokumen')
                    ->modalDescription('Gunakan hanya untuk keperluan darurat. Penanda tangan otomatis diatur melalui halaman Manajemen Penanda Tangan.')
                    ->modalSubmitActionLabel('Ya, Tetapkan Penanda Tangan')
                    ->modalCancelActionLabel('Tidak, Batal')
                    ->tooltip('Untuk keperluan darurat. Penanda tangan otomatis diatur di halaman Manajemen Penanda Tangan')
                    ->visible(fn (Export $record) => Auth::user()?->hasRole('admin')
                        && in_array($record->status, [ExportStatus::Ready, ExportStatus::Signed])
                        && str_ends_with($record->type, '_pdf'))
                    ->schema(function (Export $record): array {
                        $signerOptions = User::whereNotNull('signature_path')->orderBy('name')->pluck('name', 'id');
                        $existing = $record->signatures()->get()->keyBy('slot');
                        $isUnit = str_contains($record->type, 'unit');

                        $sections = [
                            Section::make('Verifikasi')
                                ->columns(2)
                                ->schema([
                                    Select::make('user_verifikasi')
                                        ->label('Penandatangan')
                                        ->options($signerOptions)
                                        ->default($existing->get('verifikasi')?->user_id)
                                        ->nullable()->searchable(),
                                    TextInput::make('jabatan_verifikasi')
                                        ->label('Jabatan')
                                        ->default($existing->get('verifikasi')?->label_jabatan ?? 'Ka. Komite Mutu')
                                        ->required(),
                                ]),

                            Section::make('Mengetahui')
                                ->columns(2)
                                ->schema([
                                    Select::make('user_mengetahui')
                                        ->label('Penandatangan')
                                        ->options($signerOptions)
                                        ->default($existing->get('mengetahui')?->user_id)
                                        ->nullable()->searchable(),
                                    TextInput::make('jabatan_mengetahui')
                                        ->label('Jabatan')
                                        ->default($existing->get('mengetahui')?->label_jabatan ?? 'Kabid Yanmed')
                                        ->required(),
                                ]),
                        ];

                        if ($isUnit) {
                            $sections[] = Section::make('Disetujui Oleh')
                                ->columns(2)
                                ->schema([
                                    Select::make('user_disetujui')
                                        ->label('Penandatangan')
                                        ->options($signerOptions)
                                        ->default($existing->get('disetujui')?->user_id)
                                        ->nullable()->searchable(),
                                    TextInput::make('jabatan_disetujui')
                                        ->label('Jabatan')
                                        ->default($existing->get('disetujui')?->label_jabatan ?? 'Atasan Langsung')
                                        ->required(),
                                ]);

                            $sections[] = Section::make('Disusun Oleh')
                                ->columns(2)
                                ->schema([
                                    Select::make('user_disusun_oleh')
                                        ->label('Penandatangan')
                                        ->options($signerOptions)
                                        ->default($existing->get('disusun_oleh')?->user_id)
                                        ->nullable()->searchable(),
                                    TextInput::make('jabatan_disusun_oleh')
                                        ->label('Jabatan')
                                        ->default($existing->get('disusun_oleh')?->label_jabatan ?? 'Ka./Ko. Unit')
                                        ->required(),
                                ]);
                        }

                        return $sections;
                    })
                    ->action(function (array $data, Export $record): void {
                        $isUnit = str_contains($record->type, 'unit');

                        $slots = [
                            'verifikasi' => ['user_id' => $data['user_verifikasi'] ?? null, 'label' => $data['jabatan_verifikasi']],
                            'mengetahui' => ['user_id' => $data['user_mengetahui'] ?? null, 'label' => $data['jabatan_mengetahui']],
                        ];

                        if ($isUnit) {
                            $slots['disetujui'] = ['user_id' => $data['user_disetujui'] ?? null, 'label' => $data['jabatan_disetujui'] ?? 'Atasan Langsung'];
                            $slots['disusun_oleh'] = ['user_id' => $data['user_disusun_oleh'] ?? null, 'label' => $data['jabatan_disusun_oleh'] ?? 'Ka./Ko. Unit'];
                        }

                        foreach ($slots as $slot => ['user_id' => $userId, 'label' => $label]) {
                            if (! $userId) {
                                continue;
                            }

                            ExportSignature::updateOrCreate(
                                ['export_id' => $record->id, 'slot' => $slot],
                                ['user_id' => $userId, 'label_jabatan' => $label, 'signed_at' => null, 'signed_by_id' => null],
                            );

                            $signer = User::find($userId);
                            if ($signer) {
                                Notification::make()
                                    ->title('Anda Ditunjuk sebagai Penanda Tangan')
                                    ->body("Dokumen laporan perlu tanda tangan Anda sebagai {$label}.")
                                    ->actions([
                                        Action::make('lihat')
                                            ->label('Buka Antrian TTD')
                                            ->url(url('/admin/antrian-ttd')),
                                    ])
                                    ->sendToDatabase($signer);
                            }
                        }

                        Notification::make()->title('Penanda tangan berhasil ditetapkan')->duration(3000)->success()->send();
                    }),

                Action::make('reExport')
                    ->label('Ekspor Ulang')
                    ->icon('heroicon-o-arrow-path')
                    ->color('gray')
                    ->visible(fn (Export $record) => Auth::user()?->hasRole('admin')
                        && in_array($record->status, [ExportStatus::Failed, ExportStatus::Expired]))
                    ->requiresConfirmation()
                    ->modalHeading('Ekspor Ulang Dokumen Ini?')
                    ->modalDescription('Dokumen baru akan dibuat dengan filter yang sama. Dokumen lama tetap tersimpan di riwayat.')
                    ->modalSubmitActionLabel('Ya, Ekspor Ulang')
                    ->modalCancelActionLabel('Tidak, Batal')
                    ->action(function (Export $record, self $livewire): void {
                        $filters = $record->filters ?? [];
                        $userId = $record->user_id;
                        $newExport = in_array($record->type, ['kamus_rs', 'kamus_unit'], true)
                            ? app(ExportCreationService::class)->createForBook($userId, $record->type, $filters)
                            : app(ExportCreationService::class)->create($userId, $record->type, $filters);

                        if (! $newExport) {
                            Notification::make()
                                ->title('Export masih diproses')
                                ->body('Request lain sudah memulai export lebih dahulu.')
                                ->warning()
                                ->send();

                            return;
                        }

                        $exportId = $newExport->id;
                        $livewire->trackedProcessingIds[] = $exportId;

                        match ($record->type) {
                            'laporan_rs_pdf' => ExportLaporanPdfJob::dispatch($userId, $exportId, 'rs', $filters, $filters['layer_filter'] ?? 'nasional'),
                            'laporan_rs_excel' => ExportLaporanExcelJob::dispatch($userId, $exportId, 'rs', $filters, $filters['layer_filter'] ?? 'nasional'),
                            'laporan_unit_pdf' => ExportLaporanPdfJob::dispatch($userId, $exportId, 'unit', $filters),
                            'laporan_unit_excel' => ExportLaporanExcelJob::dispatch($userId, $exportId, 'unit', $filters),
                            'pdsa_pdf' => ExportPdsaPdfJob::dispatch($userId, $exportId, array_filter([$filters['pdsa_record_id'] ?? null])),
                            'kamus_rs' => AssembleKamusRsPdfJob::dispatch($filters['book_id'], $userId, $exportId),
                            'kamus_unit' => ExportKamusPdfJob::dispatch($filters['book_id'], 'unit', $userId, $exportId, $filters['unit_id']),
                            default => null,
                        };

                        Notification::make()->title('Export ulang dimulai')->duration(3000)->success()->send();
                    }),

                // Jalan keluar bila render PDF bertanda tangan menyerah: dokumen
                // kembali ke Ready dan PDF-nya mungkin belum memuat tanda tangan
                // terakhir. Tanda tangan tidak diubah, hanya PDF-nya dibuat ulang.
                Action::make('rerenderSigned')
                    ->label('Buat Ulang PDF TTD')
                    ->icon('heroicon-o-arrow-path-rounded-square')
                    ->color('gray')
                    ->visible(fn (Export $record) => Auth::user()?->hasRole('admin')
                        && in_array($record->status, [ExportStatus::Ready, ExportStatus::Signed], true)
                        && $record->signatures->whereNotNull('signed_at')->isNotEmpty())
                    ->requiresConfirmation()
                    ->modalHeading('Buat ulang PDF bertanda tangan?')
                    ->modalDescription('PDF dibuat ulang dari tanda tangan yang sudah tersimpan. Tidak ada yang perlu menandatangani ulang.')
                    ->modalSubmitActionLabel('Ya, Buat Ulang')
                    ->modalCancelActionLabel('Tidak, Batal')
                    ->action(function (Export $record, self $livewire): void {
                        if (! app(SignatureSigningService::class)->requestRerender($record->id)) {
                            Notification::make()
                                ->title('Tidak bisa dibuat ulang')
                                ->body('Dokumen sedang diproses atau belum punya tanda tangan. Muat ulang halaman.')
                                ->warning()
                                ->send();

                            return;
                        }

                        $livewire->trackedProcessingIds[] = $record->id;

                        Notification::make()->title('PDF bertanda tangan sedang dibuat ulang')->duration(3000)->success()->send();
                    }),
            ])
            ->defaultSort('created_at', 'desc')
            ->striped()
            ->paginated([10, 25, 50]);
    }
}
