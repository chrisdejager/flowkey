<?php

declare(strict_types=1);

namespace App\Library\Infrastructure\Fake;

use App\Library\Application\Port\OtherEntryKind;

/**
 * One entry of a playlist or of Liked songs in the fake source: which track, and when the DJ added it. An entry can
 * also be no track of the source, as in Spotify: a local file (a file on the DJ's computer that Spotify plays in their
 * app), an episode, or a track Spotify removed (unavailable). Such an other entry holds a position in the playlist and
 * is left out of its items and of Liked songs.
 */
final readonly class FakeItem
{
    /**
     * @param string              $track   the track's id; for an other entry its name, '' when it has none
     * @param string|null         $addedAt ISO 8601 (DATE_ATOM), null when the export has none
     * @param OtherEntryKind|null $other   what the entry is when it is no track; null for a track
     * @param string|null         $by      an other entry's artists or show
     */
    public function __construct(public string $track, public ?string $addedAt = null, public ?OtherEntryKind $other = null, public ?string $by = null)
    {
    }

    public static function localFile(string $name, ?string $by = null): self
    {
        return new self($name, other: OtherEntryKind::LocalFile, by: $by);
    }

    public static function episode(string $name, ?string $show = null): self
    {
        return new self($name, other: OtherEntryKind::Episode, by: $show);
    }

    public static function unavailable(): self
    {
        return new self('', other: OtherEntryKind::Unavailable);
    }
}
