<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

#[Fillable(['user_id', 'type', 'status', 'filters', 'file_path', 'signed_file_path', 'first_signer_id', 'first_signed_at', 'second_signer_id', 'second_signed_at', 'expires_at'])]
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
            'filters'          => 'array',
            'first_signed_at'  => 'datetime',
            'second_signed_at' => 'datetime',
            'expires_at'       => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function firstSigner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'first_signer_id');
    }

    public function secondSigner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'second_signer_id');
    }

    public function isOwnedBy(User $user): bool
    {
        return $this->user_id === $user->id;
    }

    public function getDownloadPath(): ?string
    {
        return $this->signed_file_path ?? $this->file_path;
    }
}
