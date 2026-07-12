<?php

declare(strict_types=1);

namespace App\Data;

final readonly class SignatureEligibility
{
    public function __construct(
        public bool $eligible,
        public string $code,
        public string $title,
        public string $message,
    ) {}

    public static function ready(): self
    {
        return new self(true, 'ready', 'Siap ditandatangani', 'Tanda tangan digital siap digunakan.');
    }

    public static function blocked(string $code, string $title, string $message): self
    {
        return new self(false, $code, $title, $message);
    }
}
