<?php

declare(strict_types=1);

namespace App\Library\Application\Sync;

/** What the persistence layer keeps in memory while the sync runs (DoctrineUnitOfWork). */
interface UnitOfWork
{
    /**
     * Forgets every entity loaded so far: playlists, labels, all of them, so a long sync's flush does not get slower
     * with each playlist. Whatever the caller still holds must be fetched again before it is saved.
     */
    public function clear(): void;
}
