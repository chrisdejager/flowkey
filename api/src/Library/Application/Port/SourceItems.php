<?php

declare(strict_types=1);

namespace App\Library\Application\Port;

use App\Library\Domain\InvalidValue;

/**
 * A playlist's items as a MusicSource hands them out: its tracks in order, and its entries that are no track of that
 * source (Spotify: a local file, an episode, a track Spotify removed, an empty entry) at their positions there. The
 * index leaves those out of the playlist's items, so behind the first of them the index's positions are lower than the
 * source's (see Playlist::holdsOtherEntries); it keeps them as rows to show (OtherEntry).
 */
final readonly class SourceItems
{
    /**
     * @param list<SourceTrack> $tracks
     * @param list<OtherEntry>  $otherEntries in position order; the tracks fill the positions between them
     */
    public function __construct(public array $tracks, public array $otherEntries = [])
    {
        $previous = -1;
        foreach ($otherEntries as $entry) {
            $at = $entry->position->value;
            if ($at <= $previous) {
                throw new InvalidValue(\sprintf('Other entries take positions in order, one each; got %d after %d.', $at, $previous));
            }
            if ($at >= $this->entryCount()) {
                throw new InvalidValue(\sprintf('An other entry at %d lies past the playlist\'s %d entries.', $at, $this->entryCount()));
            }
            $previous = $at;
        }
    }

    /** Every entry of the playlist in the source, tracks and other entries. */
    public function entryCount(): int
    {
        return \count($this->tracks) + \count($this->otherEntries);
    }
}
