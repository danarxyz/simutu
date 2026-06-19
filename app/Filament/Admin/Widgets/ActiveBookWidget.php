<?php

namespace App\Filament\Admin\Widgets;

use App\Enums\BookStatus;
use App\Filament\Admin\Resources\BookResource;
use App\Models\Book;
use Filament\Widgets\Widget;

class ActiveBookWidget extends Widget
{
    protected string $view = 'filament.admin.widgets.active-book-widget';

    protected int|string|array $columnSpan = 'full';

    public function getViewData(): array
    {
        $book = Book::where('status', BookStatus::Active)
            ->withCount('bookIndicators')
            ->first();

        return [
            'book' => $book,
            'editUrl' => $book ? BookResource::getUrl('edit', ['record' => $book]) : null,
        ];
    }
}
