<?php

declare(strict_types=1);

namespace App\AudioSources\Deezer;

/**
 * A track on Deezer that has a preview. The preview's URL is signed and short-lived: fetched right before the
 * analysis, never stored (one-way door 12).
 */
final readonly class DeezerTrack
{
    public function __construct(public int $id, public string $preview)
    {
        if ('' === $preview) {
            throw new \InvalidArgumentException(\sprintf('Deezer track %d has no preview.', $id));
        }
    }
}
