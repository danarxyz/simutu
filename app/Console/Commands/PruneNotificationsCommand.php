<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Notifications\DatabaseNotification;

/**
 * Replaces a `model:prune --model=DatabaseNotification` schedule that never did anything:
 * Laravel's DatabaseNotification does not use the Prunable trait, so model:prune skipped it
 * and the notifications table grew without bound.
 *
 * Only read notifications are pruned. An unread notification is still an open task for
 * someone, no matter how old it is.
 */
#[Signature('app:prune-notifications {--days=90 : Umur minimal notifikasi terbaca yang dihapus}')]
#[Description('Hapus notifikasi yang sudah dibaca dan lebih tua dari N hari')]
class PruneNotificationsCommand extends Command
{
    public function handle(): int
    {
        $days = (int) $this->option('days');

        if ($days < 1) {
            $this->error('Opsi --days harus minimal 1.');

            return self::FAILURE;
        }

        $deleted = DatabaseNotification::query()
            ->whereNotNull('read_at')
            ->where('created_at', '<', now()->subDays($days))
            ->delete();

        $this->info("{$deleted} notifikasi terbaca yang lebih tua dari {$days} hari dihapus.");

        return self::SUCCESS;
    }
}
