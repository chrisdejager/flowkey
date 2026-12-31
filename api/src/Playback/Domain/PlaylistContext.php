<?php

declare(strict_types=1);

namespace App\Playback\Domain;

/**
 * The playlist to play a track in, as its source knows it: played there, the track is followed by the rest of that
 * playlist with the DJ's transitions, not by whatever the source picks. Like TrackReference, the source is a plain
 * name.
 */
final readonly class PlaylistContext
{
    public function __construct(public string $source, public string $externalId)
    {
        if ('' === $source || '' === $externalId) {
            throw new InvalidValue('A playlist context needs a source and the id the source uses.');
        }
    }
}
