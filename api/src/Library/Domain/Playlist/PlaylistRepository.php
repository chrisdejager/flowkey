<?php

declare(strict_types=1);

namespace App\Library\Domain\Playlist;

use App\Library\Domain\PlaylistId;
use App\Library\Domain\PlaylistReference;
use App\Shared\Domain\UserId;

interface PlaylistRepository
{
    /** A new, unused id for a playlist that is indexed for the first time. */
    public function nextId(): PlaylistId;

    /** The DJ's playlist with this id; throws UnknownPlaylist when the index has none (or it is someone else's). */
    public function get(UserId $user, PlaylistId $id): Playlist;

    /** The DJ's playlist with this id, or null when the index has none. */
    public function find(UserId $user, PlaylistId $id): ?Playlist;

    public function byReference(UserId $user, PlaylistReference $reference): ?Playlist;

    /** Writes the playlist right away; a save with an outdated version fails (optimistic lock). */
    public function save(Playlist $playlist): void;
}
