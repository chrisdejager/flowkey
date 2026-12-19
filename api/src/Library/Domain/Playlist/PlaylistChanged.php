<?php

declare(strict_types=1);

namespace App\Library\Domain\Playlist;

use App\Library\Domain\PlaylistId;
use App\Library\Domain\SnapshotId;

/**
 * The change was made for another version of the playlist than the one in the source (409 playlist_changed): the index
 * holds another snapshot (it changed in the source and was reloaded, or the same change was sent twice), or the
 * source's items differ from the index's right before the change. Nothing changed.
 */
final class PlaylistChanged extends \DomainException
{
    private function __construct(string $message)
    {
        parent::__construct($message);
    }

    /** The index holds another snapshot than the one the change was made for. */
    public static function sinceShown(PlaylistId $playlist, SnapshotId $indexed, SnapshotId $expected): self
    {
        return new self(\sprintf('Playlist %s is at snapshot %s, not %s: it changed in the source.', $playlist->toString(), $indexed->value, $expected->value));
    }

    /** The source's items differ from the index's; the index was reloaded. */
    public static function inSource(PlaylistId $playlist): self
    {
        return new self(\sprintf('Playlist %s changed in the source; the index was reloaded.', $playlist->toString()));
    }
}
