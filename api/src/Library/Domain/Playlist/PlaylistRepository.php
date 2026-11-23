<?php

declare(strict_types=1);

namespace App\Library\Domain\Playlist;

use App\Library\Domain\PlaylistId;
use App\Library\Domain\PlaylistReference;
use App\Library\Domain\UserId;

interface PlaylistRepository
{
    /** A new, unused id for a playlist that is indexed for the first time. */
    public function nextId(): PlaylistId;

    public function byReference(UserId $user, PlaylistReference $reference): ?Playlist;

    /** Writes the playlist right away; a save with an outdated version fails (optimistic lock). */
    public function save(Playlist $playlist): void;
}
