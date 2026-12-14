<?php

declare(strict_types=1);

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum SatuanPengukur: string implements HasLabel
{
    case Persentase = 'persentase';
    case Permil = 'permil';
    case Rasio = 'rasio';
    case Indeks = 'indeks';
    case JumlahHari = 'jumlah_hari';
    case JumlahKejadian = 'jumlah_kejadian';

    public static function fromNullable(?string $value): self
    {
        return self::tryFrom((string) $value) ?? self::Persentase;
    }

    /**
     * Satuan dari snapshot mentah. Bila indikatornya tersedia, pakai
     * BookIndicator::resolveSatuan() supaya snapshot lama yang tidak memuat
     * satuan jatuh ke kamus, bukan diam-diam menjadi persentase.
     */
    public static function fromSnapshot(array $snapshot): self
    {
        return self::fromNullable($snapshot['satuan_pengukur'] ?? null);
    }

    public function getLabel(): string
    {
        return match ($this) {
            self::Persentase => 'Persentase',
            self::Permil => 'Permil',
            self::Rasio => 'Rasio',
            self::Indeks => 'Indeks',
            self::JumlahHari => 'Jumlah Hari',
            self::JumlahKejadian => 'Jumlah Kejadian',
        };
    }

    /**
     * Hasil akhir berupa hitungan absolut: numerator saja, tanpa penyebut.
     * Angka kejadian dan jumlah hari tidak boleh dipersentasekan.
     */
    public function isAbsolute(): bool
    {
        return match ($this) {
            self::JumlahHari, self::JumlahKejadian => true,
            default => false,
        };
    }

    public function multiplier(): float
    {
        return match ($this) {
            self::Persentase => 100.0,
            self::Permil => 1000.0,
            default => 1.0,
        };
    }

    public function suffix(): string
    {
        return match ($this) {
            self::Persentase => '%',
            self::Permil => '‰',
            self::Rasio, self::Indeks => '',
            self::JumlahHari => ' hari',
            self::JumlahKejadian => ' kejadian',
        };
    }

    public function numeratorLabel(): string
    {
        return $this->isAbsolute() ? 'Jumlah' : 'Pembilang (N)';
    }

    /**
     * Batas atas target yang masuk akal. Null = tidak dibatasi
     * (rasio, indeks, dan hitungan absolut tidak punya plafon).
     */
    public function maxTarget(): ?float
    {
        return match ($this) {
            self::Persentase => 100.0,
            self::Permil => 1000.0,
            default => null,
        };
    }

    /**
     * Capaian satu baris atau satu agregat. Null = tidak bisa dihitung
     * (penyebut nol pada satuan berbasis rasio).
     */
    public function hitung(float $numerator, float $denominator): ?float
    {
        if ($this->isAbsolute()) {
            return round($numerator, 2);
        }

        if ($denominator <= 0) {
            return null;
        }

        return round($numerator / $denominator * $this->multiplier(), 2);
    }

    public function format(?float $value): string
    {
        if ($value === null) {
            return '-';
        }

        return $this->formatNumber($value).$this->suffix();
    }

    public function targetLabel(?float $target, TargetType $targetType, bool $bolehLebih = false): string
    {
        if ($target === null) {
            return '-';
        }

        return $targetType->symbolFor($target, $bolehLebih ? null : $this->maxTarget()).' '.$this->formatNumber($target).$this->suffix();
    }

    /**
     * Format angka Excel. Satuan ditulis sebagai teks, bukan format persen bawaan
     * Excel, karena format bawaan mengalikan nilainya dengan 100.
     */
    public function excelFormat(): string
    {
        return match ($this) {
            self::Persentase, self::Permil => '0.00"'.$this->suffix().'"',
            self::Rasio, self::Indeks => '0.00',
            self::JumlahHari => '0.0"'.$this->suffix().'"',
            self::JumlahKejadian => '0"'.$this->suffix().'"',
        };
    }

    /**
     * Uraian yang wajib ada supaya satuan ini bisa dihitung. Hitungan absolut hanya
     * butuh pembilang; satuan lain butuh pembilang dan penyebut. Isian "-" dianggap kosong.
     *
     * @return 'numerator'|'denominator'|null kolom yang belum terisi
     */
    public function definisiBermasalah(?string $numerator, ?string $denominator): ?string
    {
        return match (true) {
            self::uraianKosong($numerator) => 'numerator',
            ! $this->isAbsolute() && self::uraianKosong($denominator) => 'denominator',
            default => null,
        };
    }

    public static function uraianKosong(?string $uraian): bool
    {
        return preg_match('/[\p{L}\p{N}]/u', (string) $uraian) !== 1;
    }

    private function formatNumber(float $value): string
    {
        return rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.');
    }
}
