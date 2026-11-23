<?php

declare(strict_types=1);

namespace App\Library\Domain;

/** An item's place in a playlist, from 0. Items are addressed by position, since a track can be in a playlist twice. */
final readonly class Position
{
    public function __construct(public int $value)
    {
        if ($value < 0) {
            throw new InvalidValue(\sprintf('A position is 0 or more, got %d.', $value));
        }
    }
}
