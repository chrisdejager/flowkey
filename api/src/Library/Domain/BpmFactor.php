<?php

declare(strict_types=1);

namespace App\Library\Domain;

/**
 * How the DJ corrects a BPM that is half or double the real one (spec, US10): kept as this factor, never as a new BPM,
 * so it still holds when the provider's BPM is fetched again. The corrected BPM is the provider's times the factor, used
 * everywhere a BPM shows and in matching; the read models multiply in SQL (Infrastructure\Dbal\Query\CorrectedBpm).
 */
enum BpmFactor
{
    /** The factor of a BPM the DJ did not correct: what the command sends to take a correction away. */
    public const float NONE = 1.0;

    case Half;
    case Double;

    public static function fromNumber(float $number): self
    {
        return match ($number) {
            0.5 => self::Half,
            2.0 => self::Double,
            default => throw new InvalidValue(\sprintf('A BPM correction is 0.5 or 2, got %s.', $number)),
        };
    }

    public function number(): float
    {
        return match ($this) {
            self::Half => 0.5,
            self::Double => 2.0,
        };
    }
}
