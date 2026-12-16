<?php

declare(strict_types=1);

namespace App\Library\Application\Sync;

use App\Library\Application\Port\OtherEntry;
use App\Library\Domain\PlaylistId;

/**
 * The other entries of an indexed playlist, kept as rows to show between its tracks (not in the Playlist aggregate: a
 * playlist only holds tracks of its own source). Written with the playlist, in its transaction, so they are there
 * exactly when Playlist::holdsOtherEntries is true.
 */
interface OtherEntryStore
{
    /** @param list<OtherEntry> $entries the playlist's other entries become exactly these */
    public function replace(PlaylistId $playlist, array $entries): void;

    /** @return list<OtherEntry> in position order */
    public function of(PlaylistId $playlist): array;
}
