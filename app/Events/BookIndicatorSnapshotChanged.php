<?php

namespace App\Events;

use App\Models\BookIndicator;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Definisi ukur indikator di sebuah buku berubah, jadi seluruh capaian setahun
 * yang sudah tersimpan di cache dihitung dengan aturan lama.
 */
class BookIndicatorSnapshotChanged implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public readonly BookIndicator $bookIndicator) {}
}
