<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\BookStatus;
use App\Enums\SatuanPengukur;
use App\Models\BookIndicator;
use App\Models\Indicator;
use Illuminate\Support\Collection;

/**
 * Menjaga satuan pengukur di buku tetap sama dengan kamus indikator.
 *
 * Snapshot buku (ADR-008) membekukan judul dan target supaya laporan lama tidak
 * bergeser. Satuan berbeda sifatnya: ia menentukan cara angka dihitung. Bila kamus
 * sudah "Jumlah Kejadian" sementara buku masih "Persentase", operator mengisi
 * jumlah tanpa penyebut dan laporan membuang baris itu. Karena itu koreksi satuan
 * diteruskan ke buku yang masih berjalan (draft dan aktif). Buku arsip tidak
 * disentuh kecuali diminta tegas lewat perintah indikator:audit-satuan.
 */
class SatuanBukuService
{
    /**
     * Definisi ukur yang harus pindah bersama. Satuan tanpa targetnya menghasilkan
     * target ngawur: 100 persen berubah menjadi "100 kejadian".
     */
    private const DEFINISI_UKUR = [
        'satuan_pengukur', 'target_pencapaian', 'target_type', 'numerator', 'denominator', 'formula',
    ];

    private const URAIAN = ['numerator', 'denominator', 'formula'];

    /** @return Collection<int, BookIndicator> baris buku yang benar-benar diubah */
    public function selaraskan(Indicator $indicator, bool $termasukArsip = false): Collection
    {
        return $this->belumSelaras($indicator, $termasukArsip)
            ->each(function (BookIndicator $bookIndicator) use ($indicator): void {
                $snapshot = $bookIndicator->snapshot_data ?? [];
                $satuanBerbeda = $snapshot['satuan_pengukur'] !== $indicator->satuan_pengukur;

                // Satuan yang sudah sama berarti targetnya tetap milik buku (ADR-008).
                $kolom = $satuanBerbeda ? self::DEFINISI_UKUR : self::URAIAN;
                $definisi = array_intersect_key($indicator->toArray(), array_flip($kolom));

                // Target buku arsip adalah keputusan tahun itu (boleh sengaja kosong),
                // jadi yang dikoreksi hanya cara hitungnya.
                if ($bookIndicator->book->status === BookStatus::Archived) {
                    unset($definisi['target_pencapaian'], $definisi['target_type']);
                }

                $bookIndicator->update([
                    'snapshot_data' => array_merge($snapshot, $definisi),
                ]);
            })
            ->values();
    }

    /** @return Collection<int, BookIndicator> */
    public function belumSelaras(Indicator $indicator, bool $termasukArsip = false): Collection
    {
        $satuan = SatuanPengukur::tryFrom((string) $indicator->satuan_pengukur);

        // Draft dan indikator yang satuannya belum dipilih tidak punya apa pun untuk diteruskan.
        if ($satuan === null || $indicator->draft_data !== null) {
            return collect();
        }

        return BookIndicator::query()
            ->where('indicator_id', $indicator->id)
            ->whereHas('book', fn ($q) => $q->when(
                ! $termasukArsip,
                fn ($q) => $q->whereIn('status', [BookStatus::Draft, BookStatus::Active]),
            ))
            ->with(['book', 'indicator'])
            ->get()
            ->filter(fn (BookIndicator $bookIndicator): bool => $this->berbeda($bookIndicator, $indicator, $satuan))
            ->values();
    }

    private function berbeda(BookIndicator $bookIndicator, Indicator $indicator, SatuanPengukur $satuan): bool
    {
        $snapshot = $bookIndicator->snapshot_data ?? [];

        // Snapshot tanpa satuan sudah membaca satuan kamus (BookIndicator::resolveSatuan).
        if (! isset($snapshot['satuan_pengukur'])) {
            return false;
        }

        if ($snapshot['satuan_pengukur'] !== $satuan->value) {
            return true;
        }

        // Satuannya sama, tetapi uraian pembilang/penyebut di buku masih kosong ("-")
        // sedangkan kamus sudah dilengkapi.
        return $satuan->definisiBermasalah($snapshot['numerator'] ?? null, $snapshot['denominator'] ?? null) !== null
            && $satuan->definisiBermasalah($indicator->numerator, $indicator->denominator) === null;
    }
}
