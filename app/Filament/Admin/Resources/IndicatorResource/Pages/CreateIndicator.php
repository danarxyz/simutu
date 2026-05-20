<?php

namespace App\Filament\Admin\Resources\IndicatorResource\Pages;

use App\Filament\Admin\Resources\IndicatorResource;
use App\Models\Indicator;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Filament\Resources\Pages\CreateRecord\Concerns\HasWizard;
use Filament\Schemas\Components\Wizard\Step;

class CreateIndicator extends CreateRecord
{
    use HasWizard;

    protected static string $resource = IndicatorResource::class;

    protected function getSteps(): array
    {
        return [
            Step::make('Identitas')
                ->description('Informasi dasar')
                ->icon('heroicon-o-information-circle')
                ->schema([
                    TextInput::make('judul_indikator')->label('Judul Indikator')->required()->maxLength(255)->columnSpanFull(),
                    Select::make('layer')->label('Kategori')->options([
                        'nasional' => 'Nasional (INM)', 'prioritas_rs' => 'Prioritas RS (IMP-RS)',
                        'prioritas_unit' => 'Prioritas Unit (IMP-Unit)', 'unit' => 'Unit (IM-Unit)',
                    ])->required(),
                    Select::make('dimensi_mutu')->label('Dimensi Mutu')->options([
                        'keselamatan' => 'Keselamatan', 'efektivitas' => 'Efektivitas',
                        'berorientasi_pasien' => 'Berorientasi Pasien', 'ketepatan_waktu' => 'Ketepatan Waktu',
                        'efisiensi' => 'Efisiensi', 'keadilan' => 'Keadilan',
                    ])->nullable(),
                    Select::make('jenis_indikator')->label('Jenis')->options([
                        'input' => 'Input', 'proses' => 'Proses', 'output' => 'Output', 'outcome' => 'Outcome',
                    ])->nullable(),
                    Select::make('satuan_pengukur')->label('Satuan')->options([
                        'persentase' => 'Persentase', 'permil' => 'Permil', 'rasio' => 'Rasio',
                        'jumlah_hari' => 'Jumlah Hari', 'jumlah_kejadian' => 'Jumlah Kejadian',
                    ])->nullable(),
                    Textarea::make('dasar_pemikiran')->label('Dasar Pemikiran')->nullable()->columnSpanFull(),
                    Textarea::make('tujuan_peningkatan_mutu')->label('Tujuan')->nullable()->columnSpanFull(),
                    Textarea::make('definisi_operasional')->label('Definisi Operasional')->required()->columnSpanFull(),
                ])->columns(2),

            Step::make('Formula & Target')
                ->description('Pembilang, penyebut, target')
                ->icon('heroicon-o-calculator')
                ->schema([
                    Textarea::make('numerator')->label('Pembilang (Numerator)')->nullable()->columnSpanFull(),
                    Textarea::make('denominator')->label('Penyebut (Denominator)')->nullable()->columnSpanFull(),
                    TextInput::make('target_pencapaian')->label('Target (%)')->numeric()->nullable()->minValue(0)->maxValue(100),
                    Select::make('target_type')->label('Tipe Target')->options([
                        'maximize' => 'Maksimalkan (≥ target = Tercapai)',
                        'minimize' => 'Minimalkan (≤ target = Tercapai)',
                    ])->default('maximize')->required(),
                ])->columns(2),

            Step::make('Metodologi')
                ->description('Cara pengumpulan data')
                ->icon('heroicon-o-circle-stack')
                ->schema([
                    Textarea::make('kriteria_inklusi')->label('Kriteria Inklusi')->nullable()->columnSpanFull(),
                    Textarea::make('kriteria_eksklusi')->label('Kriteria Eksklusi')->nullable()->columnSpanFull(),
                    Select::make('metode_pengumpulan_data')->label('Metode')->options([
                        'retrospektif' => 'Retrospektif', 'prospektif' => 'Prospektif', 'concurrent' => 'Concurrent',
                    ])->nullable(),
                    TextInput::make('sumber_data')->label('Sumber Data')->nullable(),
                    TextInput::make('instrumen_pengambilan_data')->label('Instrumen')->nullable(),
                    TextInput::make('besar_sample')->label('Besar Sample')->nullable(),
                    Select::make('cara_pengambilan_sample')->label('Cara Sample')->options([
                        'total' => 'Total', 'random' => 'Simple Random',
                        'stratified' => 'Stratified', 'systematic' => 'Systematic',
                    ])->nullable(),
                    Select::make('periode_pengumpulan_data')->label('Periode Pengumpulan')->options([
                        'harian' => 'Harian', 'bulanan' => 'Bulanan', 'triwulanan' => 'Triwulanan',
                        'semesteran' => 'Semesteran', 'tahunan' => 'Tahunan',
                    ])->nullable(),
                    Select::make('penyajian_data')->label('Penyajian Data')->options([
                        'tabel' => 'Tabel', 'run_chart' => 'Run Chart', 'bar_chart' => 'Bar Chart', 'pie_chart' => 'Pie Chart',
                    ])->nullable(),
                ])->columns(2),

            Step::make('Pelaporan')
                ->description('Periode & penanggung jawab')
                ->icon('heroicon-o-clipboard-document-check')
                ->schema([
                    Select::make('periode_analisa_dan_pelaporan')->label('Periode Analisa & Pelaporan')->options([
                        'bulanan' => 'Bulanan', 'triwulanan' => 'Triwulanan', 'tahunan' => 'Tahunan',
                    ])->nullable(),
                    TextInput::make('penanggung_jawab')->label('Penanggung Jawab')->nullable()->maxLength(255),
                    Toggle::make('is_active')->label('Aktif setelah disimpan')->default(true),
                ])->columns(2),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('saveDraft')
                ->label('Simpan Draft')
                ->tooltip('Simpan progress tanpa harus menyelesaikan semua langkah')
                ->color('gray')
                ->icon('heroicon-o-bookmark')
                ->action('saveDraft'),
        ];
    }

    public function saveDraft(): void
    {
        $data = $this->form->getRawState();

        $sessionKey = 'indicator_draft_id_'.auth()->id();
        $draftId = session($sessionKey);
        $draft = $draftId ? Indicator::find($draftId) : null;

        if ($draft) {
            $draft->update(['draft_data' => $data]);
        } else {
            $draft = Indicator::create([
                'judul_indikator' => $data['judul_indikator'] ?? '[Draft]',
                'layer' => $data['layer'] ?? 'unit',
                'definisi_operasional' => $data['definisi_operasional'] ?? null,
                'is_active' => false,
                'draft_data' => $data,
            ]);
            session([$sessionKey => $draft->id]);
        }

        Notification::make()
            ->title('Draft indikator tersimpan')
            ->body('Lanjutkan pengisian kapan saja dari halaman ini.')
            ->duration(3000)->success()->send();
    }

    public function mount(): void
    {
        parent::mount();

        $sessionKey = 'indicator_draft_id_'.auth()->id();
        $draftId = session($sessionKey);

        if ($draftId && $draft = Indicator::find($draftId)) {
            $this->form->fill($draft->draft_data ?? []);
        }
    }

    protected static bool $canCreateAnother = false;

    public function getTitle(): string
    {
        return 'Tambah Indikator';
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    protected function afterCreate(): void
    {
        $sessionKey = 'indicator_draft_id_'.auth()->id();
        if ($draftId = session($sessionKey)) {
            Indicator::find($draftId)?->forceDelete();
            session()->forget($sessionKey);
        }
    }
}
