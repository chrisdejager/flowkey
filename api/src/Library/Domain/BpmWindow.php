<?php

declare(strict_types=1);

namespace App\Library\Domain;

/** A BPM range, both limits included. Handed to the candidate query as parameters (least confident decision 3). */
final readonly class BpmWindow
{
    public function __construct(public float $low, public float $high)
    {
        if ($low > $high) {
            throw new InvalidValue(\sprintf('A BPM window runs from low to high, got %s to %s.', $low, $high));
        }
    }
}
