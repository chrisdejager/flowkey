<?php

declare(strict_types=1);

namespace App\Library\Domain\Playlist;

use App\Library\Domain\Position;
use App\Library\Domain\TrackReference;

/**
 * One entry of a playlist: a track at a position. An entity with its own id, because a playlist can hold the same
 * track twice and the position shifts on insert and remove (architecture, one-way door 6).
 */
final class PlaylistItem
{
    /** Handed out by the database on the first save (an identity column); null before it. */
    public private(set) ?int $id = null;

    /** The playlist it belongs to, set by Playlist when it takes the item (Doctrine writes it as playlist_id). */
    public private(set) ?Playlist $playlist = null;

    public function __construct(private Position $position, private readonly TrackReference $track, private readonly ?\DateTimeImmutable $addedAt)
    {
    }

    public function position(): Position
    {
        return $this->position;
    }

    public function track(): TrackReference
    {
        return $this->track;
    }

    /** When she added it to this playlist; null when the source does not say. */
    public function addedAt(): ?\DateTimeImmutable
    {
        return $this->addedAt;
    }

    /** Only Playlist calls this, when a change before it shifts the item. */
    public function movedTo(Position $position): void
    {
        $this->position = $position;
    }

    /** Only Playlist calls this, when the item becomes one of its items. */
    public function belongTo(Playlist $playlist): void
    {
        $this->playlist = $playlist;
    }
}
