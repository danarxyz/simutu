<?php

/**
 * Dijalankan oleh diagnosa-indikator.sh di dalam container.
 *
 * Sebuah indikator bisa hilang dari layar Input Harian karena empat sebab
 * berbeda yang di layar terlihat persis sama: barisnya tidak ada. Berkas ini
 * memisahkan keempatnya supaya yang perlu diperbaiki jelas.
 */

use App\Models\Book;
use App\Models\DailyInput;
use App\Models\IndicatorUnitMapping;
use App\Models\SubmissionPeriod;
use App\Models\Unit;
use Carbon\Carbon;

$unitFilter = getenv('DIAG_UNIT') ?: null;
$year = (int) getenv('DIAG_YEAR');
$month = (int) getenv('DIAG_MONTH');

$periodStart = Carbon::create($year, $month, 1)->startOfDay();
$periodEnd = Carbon::create($year, $month, 1)->endOfMonth()->endOfDay();

$line = str_repeat('=', 72);

echo PHP_EOL, "Periode yang diperiksa: {$year}-", str_pad((string) $month, 2, '0', STR_PAD_LEFT), PHP_EOL;

$activeBook = Book::where('year', $year)->where('status', 'active')->first();

if (! $activeBook) {
    echo PHP_EOL, "SEBAB UTAMA: tidak ada buku AKTIF untuk tahun {$year}.", PHP_EOL;

    $any = Book::where('year', $year)->get(['id', 'year', 'status']);

    if ($any->isEmpty()) {
        echo "  Tidak ada buku tahun {$year} sama sekali.", PHP_EOL;
        echo '  Perbaikan: buat buku tahun ini di panel admin, lalu aktifkan.', PHP_EOL;
    } else {
        foreach ($any as $b) {
            echo "  Buku #{$b->id} tahun {$b->year} status={$b->status}", PHP_EOL;
        }
        echo '  Perbaikan: aktifkan buku tersebut di panel admin.', PHP_EOL;
    }

    echo '  Selama ini belum beres, TIDAK ADA indikator yang bisa diisi.', PHP_EOL;

    return;
}

echo "Buku aktif: #{$activeBook->id} (tahun {$activeBook->year})", PHP_EOL;

$units = Unit::query()
    ->when($unitFilter, fn ($q) => $q->where('name', 'ilike', '%'.$unitFilter.'%'))
    ->orderBy('name')
    ->get();

if ($units->isEmpty()) {
    echo PHP_EOL, "Tidak ada unit yang cocok dengan \"{$unitFilter}\".", PHP_EOL;

    return;
}

foreach ($units as $unit) {
    echo PHP_EOL, $line, PHP_EOL, $unit->name, PHP_EOL, $line, PHP_EOL;

    echo '  Unit aktif : ', $unit->is_active ? 'ya' : 'TIDAK  <- layar terkunci, tidak bisa diisi', PHP_EOL;
    echo '  PIC        : ', $unit->pic_user_id ? 'ada' : 'KOSONG', PHP_EOL;

    $period = SubmissionPeriod::withoutGlobalScopes()
        ->where('unit_id', $unit->id)
        ->where('book_id', $activeBook->id)
        ->where('period_year', $year)
        ->where('period_month', $month)
        ->first();

    if (! $period) {
        echo '  Periode    : TIDAK ADA  <- tidak ada yang bisa diisi bulan ini', PHP_EOL;
        echo '               Perbaikan: php artisan app:sync-submission-periods', PHP_EOL;
    } else {
        echo "  Periode    : {$period->status}";
        echo in_array($period->status, ['open', 'draft'], true)
            ? PHP_EOL
            : '  <- tidak terbuka, input ditolak'.PHP_EOL;
    }

    $maps = IndicatorUnitMapping::withoutGlobalScopes()
        ->join('book_indicators', 'book_indicators.id', '=', 'indicator_unit_mappings.book_indicator_id')
        ->join('books', 'books.id', '=', 'book_indicators.book_id')
        ->join('indicators', 'indicators.id', '=', 'book_indicators.indicator_id')
        ->where('indicator_unit_mappings.unit_id', $unit->id)
        ->select([
            'indicator_unit_mappings.id',
            'indicator_unit_mappings.created_at',
            'books.year as book_year',
            'books.status as book_status',
            'indicators.judul_indikator',
        ])
        ->orderBy('indicators.judul_indikator')
        ->get();

    if ($maps->isEmpty()) {
        echo '  Tidak ada indikator dipetakan ke unit ini sama sekali.', PHP_EOL;

        continue;
    }

    echo '  Indikator ('.$maps->count().'):', PHP_EOL;

    foreach ($maps as $m) {
        $judul = mb_substr($m->judul_indikator, 0, 60);
        $created = Carbon::parse($m->created_at);
        $sebab = [];

        if ((int) $m->book_year !== $year) {
            $sebab[] = "ada di buku tahun {$m->book_year}, bukan {$year}";
        }

        if ($m->book_status !== 'active') {
            $sebab[] = "buku berstatus {$m->book_status}, bukan active";
        }

        if ($created->gt($periodEnd)) {
            $sebab[] = 'dipetakan '.$created->format('d M Y').', setelah bulan ini berakhir';
        }

        if ($sebab !== []) {
            echo '   [X] ', $judul, PHP_EOL;
            foreach ($sebab as $s) {
                echo '       sebab: ', $s, PHP_EOL;
            }

            continue;
        }

        $terisi = DailyInput::withoutGlobalScopes()
            ->where('mapping_id', $m->id)
            ->whereBetween('input_date', [$periodStart, $periodEnd])
            ->count();

        $catatan = $created->gt($periodStart)
            ? '  (dipetakan '.$created->format('d M').', tidak dihitung kelengkapan)'
            : '';

        echo '   [v] ', $judul, " | terisi {$terisi} hari", $catatan, PHP_EOL;
    }
}

echo PHP_EOL, '[v] bisa diisi     [X] tidak bisa diisi, sebabnya tertulis di bawahnya', PHP_EOL, PHP_EOL;
