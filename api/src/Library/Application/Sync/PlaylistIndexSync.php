<?php

declare(strict_types=1);

namespace App\Library\Application\Sync;

use App\Library\Application\Port\MusicSource;
use App\Library\Application\Port\SourcePlaylist;
use App\Library\Domain\Playlist\Playlist;
use App\Library\Domain\Playlist\PlaylistItem;
use App\Library\Domain\Playlist\PlaylistRepository;
use App\Library\Domain\Position;
use App\Library\Domain\UserId;

/**
 * Sync 1: brings the index in line with the source: the playlists whose snapshot changed (with their items), her
 * Liked songs, found on, then key/BPM for the recordings that have none. Every step is idempotent: an unchanged
 * snapshot is skipped, found on only moves earlier and a recording with a key/BPM status is not looked up again, so a
 * second run changes nothing.
 */
final readonly class PlaylistIndexSync
{
    public function __construct(
        private MusicSource $source,
        private PlaylistRepository $playlists,
        private RecordingResolver $recordings,
        private LikedSongStore $likedSongs,
        private FoundOnStore $foundOn,
        private AudioFeatureFill $audioFeatures,
    ) {
    }

    public function syncAll(UserId $user): SyncReport
    {
        $added = $changed = $unchanged = 0;
        $earliest = new EarliestAddedAt();

        foreach ($this->source->playlists() as $found) {
            $indexed = $this->playlists->byReference($user, $found->reference);
            if (null !== $indexed && $indexed->snapshot()->equals($found->snapshot)) {
                ++$unchanged;
                continue;
            }

            $items = $this->items($found, $earliest);
            if (null === $indexed) {
                $indexed = Playlist::fromSource($this->playlists->nextId(), $user, $found->reference, $found->name,
                    $found->snapshot, $found->editable, $found->itemsKnown, $found->trackCount, $items);
                ++$added;
            } else {
                $indexed->replacedBySource($found->name, $found->snapshot, $found->editable, $found->itemsKnown, $found->trackCount, $items);
                ++$changed;
            }
            $this->playlists->save($indexed);
        }

        $likedSongs = $this->source->likedSongs();
        foreach ($likedSongs as $track) {
            $earliest->add($this->recordings->resolve($track), $track->addedAt);
        }
        $this->likedSongs->replace($user, $likedSongs);
        $this->foundOn->recordEarliest($user, $earliest->byRecording());

        return new SyncReport($added, $changed, $unchanged, \count($likedSongs), $this->audioFeatures->fillMissing($user));
    }

    /** @return list<PlaylistItem> */
    private function items(SourcePlaylist $playlist, EarliestAddedAt $earliest): array
    {
        $items = []; // MusicSource::items() is empty for a playlist whose items are not known
        foreach ($this->source->items($playlist->reference) as $position => $track) {
            $earliest->add($this->recordings->resolve($track), $track->addedAt);
            $items[] = new PlaylistItem(new Position($position), $track->reference, $track->addedAt);
        }

        return $items;
    }
}
