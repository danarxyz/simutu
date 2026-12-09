<?php

namespace Tests\Support;

use Filament\Notifications\Livewire\Notifications;
use Filament\Notifications\Notification;
use PHPUnit\Framework\Assert;

/**
 * Memeriksa judul dan isi notifikasi Filament yang dilihat pengguna.
 * Notifikasi diambil dari sesi saat dibaca, jadi satu panggilan memeriksa keduanya.
 */
trait AssertsNotifiedMessage
{
    protected function assertNotifiedWith(string $title, string $bodyContains): void
    {
        $component = new Notifications;
        $component->mount();

        /** @var Notification|null $found */
        $found = $component->notifications->first(fn (Notification $n): bool => $n->getTitle() === $title);

        Assert::assertNotNull($found, "Notifikasi \"{$title}\" tidak dikirim.");
        Assert::assertStringContainsString($bodyContains, (string) $found->getBody());
    }
}
