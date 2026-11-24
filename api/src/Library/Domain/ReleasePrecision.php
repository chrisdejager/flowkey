<?php

declare(strict_types=1);

namespace App\Library\Domain;

/** How much of a release date the source knows (architecture, one-way door 5). */
enum ReleasePrecision: string
{
    case Year = 'year';
    case Month = 'month';
    case Day = 'day';
}
