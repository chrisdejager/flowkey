<?php

declare(strict_types=1);

namespace App\Library\Domain\Playlist;

use App\Library\Domain\PlaylistId;
use App\Library\Domain\SnapshotId;

/**
 * The change was made for another version of the playlist than the index holds (409 playlist_changed): it changed in
 * the source, or the same change was sent twice. Nothing changed.
 */
final class PlaylistChanged extends \DomainException
{
    public function __construct(PlaylistId $playlist, SnapshotId $indexed, SnapshotId $expected)
    {
        parent::__construct(\sprintf('Playlist %s is at snapshot %s, not %s: it changed in the source.', $playlist->toString(), $indexed->value, $expected->value));
    }
}
