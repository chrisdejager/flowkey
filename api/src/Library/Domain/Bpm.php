<?php

declare(strict_types=1);

namespace App\Library\Domain;

/** A track's tempo in beats per minute. */
final readonly class Bpm
{
    /** How far a match may be from the selected track, both ways, limits included (spec, Matching rules). */
    private const float MATCH_RANGE = 10.0;

    public function __construct(public float $value)
    {
        if ($value <= 0) {
            throw new InvalidValue(\sprintf('A BPM is above 0, got %s.', $value));
        }
    }

    /** The BPM a match may have: 10 below to 10 above, inclusive. */
    public function window(): BpmWindow
    {
        return new BpmWindow($this->value - self::MATCH_RANGE, $this->value + self::MATCH_RANGE);
    }

    public function distanceTo(self $other): float
    {
        return abs($this->value - $other->value);
    }
}
