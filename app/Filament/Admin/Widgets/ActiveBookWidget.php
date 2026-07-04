<?php

namespace App\Filament\Admin\Widgets;

use App\Enums\BookStatus;
use App\Filament\Admin\Resources\BookResource;
use App\Models\Book;
use Filament\Widgets\Widget;
use Illuminate\Support\Facades\Cache;

class ActiveBookWidget extends Widget
{
    protected string $view = 'filament.admin.widgets.active-book-widget';

    protected int|string|array $columnSpan = 'full';

    public function getViewData(): array
    {
        $bookId = Cache::remember(
            'books.active_book_widget.id',
            now()->addMinutes(30),
            fn () => Book::where('status', BookStatus::Active)->value('id')
        );

        $book = $bookId
            ? Book::withCount('bookIndicators')->find($bookId)
            : null;

        return [
            'book' => $book,
            'editUrl' => $book ? BookResource::getUrl('edit', ['record' => $book]) : null,
        ];
    }
}
