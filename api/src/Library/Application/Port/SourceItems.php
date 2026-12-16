<?php

declare(strict_types=1);

namespace App\Library\Application\Port;

use App\Library\Domain\InvalidValue;

/**
 * A playlist's items as a MusicSource hands them out: its tracks in order, and how many of its entries are no track of
 * that source (Spotify: a local file, an episode, a track Spotify removed, an empty entry). The index leaves those out,
 * so behind the first of them the index's positions are lower than the source's (see Playlist::holdsOtherEntries).
 */
final readonly class SourceItems
{
    /** @param list<SourceTrack> $tracks */
    public function __construct(public array $tracks, public int $otherEntries = 0)
    {
        if ($otherEntries < 0) {
            throw new InvalidValue(\sprintf('A playlist cannot hold %d other entries.', $otherEntries));
        }
    }

    /** Every entry of the playlist in the source, tracks and other entries. */
    public function entryCount(): int
    {
        return \count($this->tracks) + $this->otherEntries;
    }
}
