<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

class FonnteRateLimitException extends RuntimeException
{
    private int $retryAfter;

    public function __construct(string $message = 'Fonnte API rate limit exceeded', int $retryAfter = 60)
    {
        parent::__construct($message);
        $this->retryAfter = $retryAfter;
    }

    public function retryAfter(): int
    {
        return $this->retryAfter;
    }
}
