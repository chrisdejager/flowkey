<?php

declare(strict_types=1);

namespace App\Library\Application\Sync;

use App\Library\Domain\PlaylistReference;
use App\Shared\Domain\UserId;

/**
 * The place of each indexed playlist in the DJ's library: its place in the latest listing of a library read (0 =
 * first), the order the sidebar shows (2026-12-19: the DJ's library's order, their recent sets first). Kept beside the
 * Playlist aggregate, as a read places every listed playlist, also the ones it skips as current; a playlist no longer
 * listed keeps its last place.
 */
interface LibraryOrderStore
{
    public function place(UserId $user, PlaylistReference $playlist, int $place): void;
}
