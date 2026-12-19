<?php

declare(strict_types=1);

namespace App\Library\Application\Port;

use App\Library\Domain\PlaylistId;

/**
 * One change to a playlist at a time (DbalPlaylistLock): a second request for the same playlist waits until the work
 * of the first is done, so its checks see the playlist as the first left it. Not a Transaction: the work calls the
 * source, and what it writes meanwhile (a reloaded playlist, refreshed tokens) must stay when the change fails.
 */
interface PlaylistLock
{
    /**
     * @template T
     *
     * @param \Closure(): T $work
     *
     * @return T
     */
    public function holding(PlaylistId $playlist, \Closure $work): mixed;
}
