<?php

declare(strict_types=1);

namespace App\Library\Infrastructure\Fake\Sample;

/** A track in a made-up playlist, with when the DJ added it (seconds since the epoch; null: Spotify has no Added At). */
final readonly class SampleRow
{
    public function __construct(public SampleTrack $track, public ?int $addedAt)
    {
    }
}
