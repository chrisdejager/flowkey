<?php

declare(strict_types=1);

namespace App\Library\Infrastructure\Fake\Sample;

/** A made-up artist: its name, the rhythm most of its music has, and how often a DJ's library holds it. */
final readonly class SampleArtist
{
    public function __construct(public string $name, public Rhythm $home, public float $weight)
    {
    }
}
