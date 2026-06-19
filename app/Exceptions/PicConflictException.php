<?php

namespace App\Exceptions;

use Illuminate\Support\Collection;
use RuntimeException;

class PicConflictException extends RuntimeException
{
    public function __construct(private readonly Collection $conflictingUnitNames)
    {
        parent::__construct(
            'Unit berikut sudah punya PIC: '.$conflictingUnitNames->join(', ').'. Nonaktifkan PIC lama sebelum assign yang baru.'
        );
    }

    public function unitNames(): Collection
    {
        return $this->conflictingUnitNames;
    }
}
