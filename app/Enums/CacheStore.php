<?php

declare(strict_types=1);

namespace App\Enums;

enum CacheStore: string
{
    case Redis = 'redis';
    case File = 'file';
}
