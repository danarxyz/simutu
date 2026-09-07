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

    /** Returns all slots applicable to a given export type, ordered by sort_order. */
    public static function forExportType(string $type): Collection
    {
        return static::with('user')
            ->where(fn ($q) => $q->where('applies_to', $type)->orWhere('applies_to', 'all'))
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();
    }
}
