<?php

declare(strict_types=1);

namespace App\Library\Infrastructure\Fake;

/**
 * One entry of a playlist or of Liked songs in the fake source: which track, and when she added it. A local file (a
 * file on her computer that Spotify plays in her app) is an entry too, but no track of the source: it holds a position
 * in the playlist and is left out of its items, as Spotify's local files are.
 */
final readonly class FakeItem
{
    /**
     * @param string      $track   the track's id, or a local file's name
     * @param string|null $addedAt ISO 8601 (DATE_ATOM), null when the export has none
     */
    public function __construct(public string $track, public ?string $addedAt = null, public bool $localFile = false)
    {
    }
}
