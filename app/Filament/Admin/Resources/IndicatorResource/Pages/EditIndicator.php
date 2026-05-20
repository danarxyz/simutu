<?php

namespace App\Filament\Admin\Resources\IndicatorResource\Pages;

use App\Filament\Admin\Resources\IndicatorResource;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Resources\Pages\EditRecord\Concerns\HasWizard;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Wizard\Step;

class EditIndicator extends EditRecord
{
    use HasWizard;

    protected static string $resource = IndicatorResource::class;

    protected function getSteps(): array
    {
        return [
            Step::make('Identitas')
                ->description('Informasi dasar indikator')
                ->schema([
                    Callout::make('Indikator ini sedang nonaktif. Aktifkan kembali via tombol di header sebelum data digunakan.')
                        ->warning()
                        ->visible(fn () => $this->record && ! $this->record->is_active),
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
                ->description('Pembilang, penyebut, dan target capaian')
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

            Step::make('Pelaporan & PJ')
                ->description('Periode analisa dan penanggung jawab')
                ->schema([
                    Select::make('periode_analisa_dan_pelaporan')->label('Periode Analisa & Pelaporan')->options([
                        'bulanan' => 'Bulanan', 'triwulanan' => 'Triwulanan', 'tahunan' => 'Tahunan',
                    ])->nullable(),
                    TextInput::make('penanggung_jawab')->label('Penanggung Jawab')->nullable()->maxLength(255),
                ])->columns(2),
        ];
    }

    protected function hasSkippableSteps(): bool
    {
        return true;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('toggleActive')
                ->label(fn () => $this->record->is_active ? 'Nonaktifkan' : 'Aktifkan')
                ->color('gray')
                ->icon(fn () => $this->record->is_active ? 'heroicon-o-eye-slash' : 'heroicon-o-eye')
                ->action(function () {
                    $this->record->update(['is_active' => ! $this->record->is_active]);
                    Notification::make()
                        ->title($this->record->is_active ? 'Indikator diaktifkan' : 'Indikator dinonaktifkan')
                        ->duration(3000)->success()
                        ->send();
                }),
            DeleteAction::make(),
            ForceDeleteAction::make(),
            RestoreAction::make(),
        ];
    }
}
