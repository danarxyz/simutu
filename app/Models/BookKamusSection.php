<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BookKamusSection extends Model
{
    protected $fillable = [
        'book_id',
        'jenis_kamus',
        'unit_id',
        'kunci_bab',
        'konten',
    ];

    protected static function booted(): void
    {
        static::saving(function (self $section): void {
            if ($section->konten !== null) {
                $section->konten = self::sanitizeContent($section->konten);
            }
        });
    }

    private static function sanitizeContent(string $html): string
    {
        $config = \HTMLPurifier_Config::createDefault();

        if (app()->runningUnitTests()) {
            $config->set('Cache.DefinitionImpl', null);
        } else {
            $cacheDir = storage_path('app/htmlpurifier');
            if (! is_dir($cacheDir)) {
                mkdir($cacheDir, 0775, true);
            }

            $config->set('Cache.SerializerPath', $cacheDir);
        }
        $config->set(
            'HTML.Allowed',
            'p[class|style],br,strong,b,em,i,u,s,strike,'.
            'h1[class|style],h2[class|style],h3[class|style],'.
            'ul[class|style],ol[class|style],li[class|style],'.
            'table[class|style],thead,tbody,tr[class|style],th[class|style],td[class|style],'.
            'blockquote[class|style],hr,span[class|style],div[class|style]'
        );
        $config->set('CSS.AllowedProperties', [
            'font-weight', 'font-style', 'font-size', 'text-decoration',
            'text-align', 'color', 'background-color',
            'margin', 'margin-top', 'margin-bottom', 'margin-left', 'margin-right',
            'padding', 'padding-top', 'padding-bottom', 'padding-left', 'padding-right',
            'border', 'border-collapse', 'width', 'vertical-align',
        ]);
        $config->set('URI.AllowedSchemes', []);
        $config->set('Attr.EnableID', false);
        $config->set('HTML.TargetBlank', false);

        return (new \HTMLPurifier($config))->purify($html);
    }

    public function book(): BelongsTo
    {
        return $this->belongsTo(Book::class);
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }
}
