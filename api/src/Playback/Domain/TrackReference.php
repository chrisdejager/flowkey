<?php

declare(strict_types=1);

namespace App\Playback\Domain;

/**
 * The track to play as its source knows it: the source and the source's own id. Playback does not know Library, so
 * the source is a plain name; the adapter of that source knows what to do with it.
 */
final readonly class TrackReference
{
    public function __construct(public string $source, public string $externalId)
    {
        if ('' === $source || '' === $externalId) {
            throw new InvalidValue('A track reference needs a source and the id the source uses.');
        }
    }
}
