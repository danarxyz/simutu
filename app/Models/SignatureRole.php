<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['slot', 'user_id', 'label_jabatan', 'sort_order', 'applies_to', 'active_since'])]
class SignatureRole extends Model
{
    /**
     * Peran yang benar-benar dicetak template PDF (laporan-unit-ttd, laporan-rs-pdf,
     * kamus-rs-pdf) pada posisi tetap. Kode lain tetap membuat ExportSignature dan
     * masuk Antrian TTD, tetapi tidak pernah tercetak, jadi form hanya menawarkan
     * peran ini. Slot "disusun_oleh" diisi otomatis dari PJ unit saat ekspor.
     */
    public const ROLES = [
        'mengetahui' => [
            'label' => 'Mengetahui',
            'position' => 'kotak paling kiri',
            'sort_order' => 1,
            'default_jabatan' => 'Direktur RS Prima Medika',
        ],
        'verifikasi' => [
            'label' => 'Verifikasi',
            'position' => 'kotak kedua',
            'sort_order' => 2,
            'default_jabatan' => 'Ketua Komite Mutu (PMKP)',
        ],
    ];

    protected function casts(): array
    {
        return [
            'active_since' => 'datetime',
            'sort_order' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public static function forSlot(string $slot, string $appliesTo = 'all'): ?self
    {
        return static::where('slot', $slot)->where('applies_to', $appliesTo)->first();
    }

    /**
     * Returns all slots applicable to a given export type, ordered by sort_order.
     *
     * Uniqueness is only (slot, applies_to), so one slot code can exist twice:
     * once scoped to this export type and once as the catch-all "all". Both used
     * to be returned, and since ExportSignature is keyed on (export_id, slot),
     * which one survived depended on row order and could ask the wrong official
     * to sign. The narrower row wins, because choosing a specific type is an
     * explicit override of the catch-all.
     */
    public static function forExportType(string $type): Collection
    {
        $roles = static::with('user')
            ->where(fn ($q) => $q->where('applies_to', $type)->orWhere('applies_to', 'all'))
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->sortBy(fn (self $role) => $role->applies_to === 'all' ? 1 : 0)
            ->unique('slot')
            ->sortBy([['sort_order', 'asc'], ['id', 'asc']])
            ->values();

        return new Collection($roles->all());
    }
}
