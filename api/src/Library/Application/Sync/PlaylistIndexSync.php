<?php

declare(strict_types=1);

namespace App\Library\Application\Sync;

use App\Library\Application\Port\MusicSource;
use App\Library\Domain\Playlist\Playlist;
use App\Library\Domain\Playlist\PlaylistRepository;
use App\Library\Domain\UserId;

/**
 * Sync 1: brings the index in line with the source. Idempotent: a playlist whose snapshot is unchanged is skipped,
 * so a second run changes nothing. Slice 1 indexes the playlists only; their items, Liked songs, found on and
 * key/BPM follow in slice 2.
 */
final readonly class PlaylistIndexSync
{
    public function __construct(private MusicSource $source, private PlaylistRepository $playlists)
    {
    }

    public function syncAll(UserId $user): SyncReport
    {
        $added = $changed = $unchanged = 0;

        foreach ($this->source->playlists() as $found) {
            $indexed = $this->playlists->byReference($user, $found->reference);

            if (null === $indexed) {
                $indexed = Playlist::fromSource($this->playlists->nextId(), $user, $found->reference, $found->name,
                    $found->snapshot, $found->editable, $found->itemsKnown, $found->trackCount);
                ++$added;
            } elseif ($indexed->snapshot()->equals($found->snapshot)) {
                ++$unchanged;
                continue;
            } else {
                $indexed->replacedBySource($found->name, $found->snapshot, $found->editable, $found->itemsKnown, $found->trackCount);
                ++$changed;
            }

            $this->playlists->save($indexed);
        }

        return new SyncReport($added, $changed, $unchanged);
    }
}
