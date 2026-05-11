<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

#[Fillable(['user_id', 'type', 'status', 'filters', 'file_path', 'signed_file_path', 'expires_at'])]
class Export extends Model
{
    use LogsActivity;

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logAll()->logOnlyDirty();
    }

    protected function casts(): array
    {
        return [
            'filters'    => 'array',
            'expires_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function signatures(): HasMany
    {
        return $this->hasMany(ExportSignature::class);
    }

    public function isOwnedBy(User $user): bool
    {
        return $this->user_id === $user->id;
    }

    public function getDownloadPath(): ?string
    {
        return $this->signed_file_path ?? $this->file_path;
    }

    /**
     * Returns array of signed ExportSignature records keyed by slot,
     * for use in Blade PDF template rendering.
     */
    public function getSignersForPdf(): array
    {
        $sigs = $this->signatures()->with('user')->whereNotNull('signed_at')->get()->keyBy('slot');

        return [
            'verifikasi'   => $sigs->get('verifikasi'),
            'mengetahui'   => $sigs->get('mengetahui'),
            'disusun_oleh' => $sigs->get('disusun_oleh'),
        ];
    }
}
