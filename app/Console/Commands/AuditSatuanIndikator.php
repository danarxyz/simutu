<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\SatuanPengukur;
use App\Models\BookIndicator;
use App\Models\DailyInput;
use App\Models\Indicator;
use App\Models\Scopes\MappingUnitScope;
use App\Services\SatuanBukuService;
use Illuminate\Console\Command;

/**
 * Mencari indikator yang satuannya akan menghasilkan angka salah di laporan.
 *
 * Tanpa opsi, perintah ini hanya membaca. Penyelarasan otomatis saat kamus disimpan
 * tidak menjangkau perubahan lewat SQL langsung atau yang terjadi sebelum fitur itu ada.
 */
class AuditSatuanIndikator extends Command
{
    protected $signature = 'indikator:audit-satuan
                            {--perbaiki : Samakan satuan buku draft dan aktif dengan kamus}
                            {--termasuk-arsip : Sertakan buku yang sudah diarsipkan (target tahun itu tidak diubah)}';

    protected $description = 'Periksa satuan pengukur di kamus, buku, dan data harian';

    public function handle(SatuanBukuService $service): int
    {
        $arsip = (bool) $this->option('termasuk-arsip');
        $indicators = Indicator::query()->whereNull('draft_data')->orderBy('id')->get();

        $selisih = [];
        foreach ($indicators as $indicator) {
            foreach ($service->belumSelaras($indicator, $arsip) as $row) {
                $selisih[] = [
                    $indicator->id, $indicator->judul_indikator, $row->book->year,
                    $row->satuan()->getLabel(), SatuanPengukur::fromNullable($indicator->satuan_pengukur)->getLabel(),
                ];
            }

            if ($this->option('perbaiki')) {
                $service->selaraskan($indicator, $arsip);
            }
        }

        $kamus = $indicators
            ->map(fn (Indicator $indicator): array => [$indicator->id, $indicator->judul_indikator, $this->masalahKamus($indicator)])
            ->filter(fn (array $row): bool => $row[2] !== null)
            ->values()->all();

        $data = $this->barisTanpaPenyebut();

        $this->bagian('Satuan buku berbeda dari kamus', ['ID', 'Indikator', 'Buku', 'Di buku', 'Di kamus'], $selisih);
        if ($selisih !== []) {
            $this->option('perbaiki')
                ? $this->info(count($selisih).' baris buku sudah disamakan dengan kamus.')
                : $this->warn('Jalankan lagi dengan --perbaiki untuk menyamakannya.');
        }

        $this->bagian('Isian kamus yang perlu diperbaiki admin', ['ID', 'Indikator', 'Masalah'], $kamus);
        $this->bagian('Data harian tanpa penyebut yang tidak ikut terhitung', ['ID', 'Indikator', 'Buku', 'Baris'], $data);

        $sisa = ($this->option('perbaiki') ? 0 : count($selisih)) + count($kamus) + count($data);

        return $sisa === 0 ? self::SUCCESS : self::FAILURE;
    }

    private function masalahKamus(Indicator $indicator): ?string
    {
        $satuan = SatuanPengukur::tryFrom((string) $indicator->satuan_pengukur);

        if ($satuan === null) {
            return 'Satuan belum dipilih, dihitung sebagai persentase';
        }

        // Pembilang tidak pernah melebihi penyebut, jadi N/D tanpa pengali mentok di 1.
        $mentokDiSatu = in_array($satuan, [SatuanPengukur::Rasio, SatuanPengukur::Indeks], true);
        if (! $indicator->boleh_lebih_dari_100 && ($mentokDiSatu && (float) $indicator->target_pencapaian > 1)) {
            return "{$satuan->getLabel()} paling besar 1, target {$indicator->targetLabel()} tidak mungkin sesuai";
        }

        return match ($satuan->definisiBermasalah($indicator->numerator, $indicator->denominator)) {
            'numerator' => 'Uraian pembilang kosong',
            'denominator' => "{$satuan->getLabel()} butuh penyebut, uraiannya kosong",
            null => null,
        };
    }

    /** @return list<array{int, string, int, int}> */
    private function barisTanpaPenyebut(): array
    {
        $jumlah = DailyInput::withoutGlobalScope(MappingUnitScope::class)
            ->join('indicator_unit_mappings', 'indicator_unit_mappings.id', '=', 'daily_inputs.mapping_id')
            ->whereNull('daily_inputs.denominator_value')
            ->groupBy('indicator_unit_mappings.book_indicator_id')
            ->selectRaw('indicator_unit_mappings.book_indicator_id as id, count(*) as baris')
            ->toBase()
            ->pluck('baris', 'id');

        return BookIndicator::with(['book', 'indicator'])
            ->whereKey($jumlah->keys())
            ->get()
            ->reject(fn (BookIndicator $row): bool => $row->satuan()->isAbsolute())
            ->map(fn (BookIndicator $row): array => [
                $row->indicator_id, $row->indicator?->judul_indikator ?? '-', $row->book->year, (int) $jumlah[$row->id],
            ])
            ->values()->all();
    }

    private function bagian(string $judul, array $kolom, array $baris): void
    {
        $this->newLine();
        $this->line("<options=bold>{$judul}</>: ".($baris === [] ? 'tidak ada' : count($baris)));

        if ($baris !== []) {
            $this->table($kolom, $baris);
        }
    }
}
