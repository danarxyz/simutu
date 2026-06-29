<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

class BookKamusDocument extends Model
{
    protected $fillable = [
        'book_id', 'jenis_kamus', 'unit_id', 'document_type',
        'file_path', 'original_name', 'mime_type', 'file_size',
        'page_count', 'status', 'validation_error',
        'uploaded_by', 'uploaded_at', 'replaced_by', 'replaced_at',
    ];

    protected $casts = [
        'uploaded_at' => 'datetime',
        'replaced_at' => 'datetime',
    ];

    public function book(): BelongsTo
    {
        return $this->belongsTo(Book::class);
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', 'active');
    }

    public static function activeFor(Book $book, string $documentType, string $jenisKamus = 'rs', ?int $unitId = null): ?self
    {
        return static::where('book_id', $book->id)
            ->where('jenis_kamus', $jenisKamus)
            ->where('document_type', $documentType)
            ->where('unit_id', $unitId)
            ->where('status', 'active')
            ->latest()
            ->first();
    }

    public static function allActiveForRs(Book $book): \Illuminate\Database\Eloquent\Collection
    {
        return static::where('book_id', $book->id)
            ->where('jenis_kamus', 'rs')
            ->whereNull('unit_id')
            ->where('status', 'active')
            ->get()
            ->keyBy('document_type');
    }

    public static function createForUpload(
        Book $book,
        string $documentType,
        string $filePath,
        string $originalName,
        int $fileSize,
        ?int $pageCount,
        int $uploadedBy,
        string $jenisKamus = 'rs',
        ?int $unitId = null,
    ): self {
        return static::create([
            'book_id'       => $book->id,
            'jenis_kamus'   => $jenisKamus,
            'unit_id'       => $unitId,
            'document_type' => $documentType,
            'file_path'     => $filePath,
            'original_name' => $originalName,
            'mime_type'     => 'application/pdf',
            'file_size'     => $fileSize,
            'page_count'    => $pageCount,
            'status'        => 'active',
            'uploaded_by'   => $uploadedBy,
            'uploaded_at'   => now(),
        ]);
    }

    public static function replaceDocument(
        self $old,
        string $filePath,
        string $originalName,
        int $fileSize,
        ?int $pageCount,
        int $replacedBy,
    ): self {
        return DB::transaction(function () use ($old, $filePath, $originalName, $fileSize, $pageCount, $replacedBy) {
            $old->update([
                'status'      => 'replaced',
                'replaced_by' => $replacedBy,
                'replaced_at' => now(),
            ]);

            return static::create([
                'book_id'       => $old->book_id,
                'jenis_kamus'   => $old->jenis_kamus,
                'unit_id'       => $old->unit_id,
                'document_type' => $old->document_type,
                'file_path'     => $filePath,
                'original_name' => $originalName,
                'mime_type'     => 'application/pdf',
                'file_size'     => $fileSize,
                'page_count'    => $pageCount,
                'status'        => 'active',
                'uploaded_by'   => $replacedBy,
                'uploaded_at'   => now(),
            ]);
        });
    }
}
