<?php

namespace App\Exceptions;

use RuntimeException;

class DenominatorZeroException extends RuntimeException
{
    public function __construct(int $mappingId = 0)
    {
        parent::__construct("Denominator bernilai 0 untuk mapping_id={$mappingId}. Tidak bisa hitung capaian.");
    }
}
