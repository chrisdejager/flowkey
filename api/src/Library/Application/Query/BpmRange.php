<?php

declare(strict_types=1);

namespace App\Library\Application\Query;

final readonly class BpmRange
{
    public function __construct(public float $low, public float $high)
    {
    }
}
