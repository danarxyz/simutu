<?php

namespace App\Observers;

use App\Models\BookIndicator;
use Illuminate\Support\Facades\Cache;

class BookIndicatorObserver
{
    public function created(BookIndicator $bookIndicator): void
    {
        $this->flushBookCache($bookIndicator->book_id);
    }

    public function deleted(BookIndicator $bookIndicator): void
    {
        $this->flushBookCache($bookIndicator->book_id);
    }

    private function flushBookCache(int $bookId): void
    {
        foreach (['nasional', 'prioritas_rs', 'prioritas_unit', 'unit'] as $layer) {
            Cache::forget("pemetaan:book:{$bookId}:layer:{$layer}");
        }
    }
}
