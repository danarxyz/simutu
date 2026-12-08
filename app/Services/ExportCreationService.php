<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\ExportStatus;
use App\Models\Export;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;

class ExportCreationService
{
    /**
     * Buat paling banyak satu export berstatus processing per pengguna.
     *
     * Lock Redis/cache menutup celah antara pemeriksaan guard di halaman dan
     * INSERT. Nilai null berarti request lain sudah lebih dahulu membuat export
     * atau lock sedang dipegang worker lain.
     *
     * @param  array<string, mixed>  $filters
     */
    public function create(int $userId, string $type, array $filters): ?Export
    {
        try {
            return Cache::lock("export:create:{$userId}", 10)->block(3, function () use ($userId, $type, $filters): ?Export {
                if (Export::where('user_id', $userId)
                    ->where('status', ExportStatus::Processing->value)
                    ->exists()) {
                    return null;
                }

                return Export::create([
                    'user_id' => $userId,
                    'type' => $type,
                    'status' => ExportStatus::Processing,
                    'filters' => $filters,
                ]);
            });
        } catch (LockTimeoutException) {
            return null;
        }
    }

    /**
     * Kamus RS dan Kamus Unit untuk buku yang sama memakai sumber dokumen yang
     * sama, sehingga lock-nya harus lintas pengguna dan lintas kedua tipe.
     *
     * @param  array<string, mixed>  $filters
     */
    public function createForBook(int $userId, string $type, array $filters): ?Export
    {
        $bookId = (int) ($filters['book_id'] ?? 0);

        if ($bookId < 1) {
            throw new \InvalidArgumentException('book_id wajib tersedia untuk export kamus.');
        }

        try {
            return Cache::lock("export:create:book:{$bookId}", 10)->block(3, function () use ($userId, $type, $filters, $bookId): ?Export {
                if (Export::whereIn('type', ['kamus_rs', 'kamus_unit'])
                    ->whereIn('status', [ExportStatus::Processing->value, ExportStatus::Rendering->value])
                    ->whereJsonContains('filters->book_id', $bookId)
                    ->exists()) {
                    return null;
                }

                return Export::create([
                    'user_id' => $userId,
                    'type' => $type,
                    'status' => ExportStatus::Processing,
                    'filters' => $filters,
                ]);
            });
        } catch (LockTimeoutException) {
            return null;
        }
    }
}
