<?php

declare(strict_types=1);

namespace App\Library\Application\Sync;

use App\Library\Application\Port\MusicSource;
use App\Library\Application\Port\SourcePlaylist;
use App\Library\Domain\Playlist\Playlist;
use App\Library\Domain\Playlist\PlaylistItem;
use App\Library\Domain\Playlist\PlaylistRepository;
use App\Library\Domain\PlaylistReference;
use App\Library\Domain\Position;
use App\Library\Domain\UserId;

/**
 * Sync 1 (syncAll): brings the index in line with the source: the playlists whose snapshot changed (with their
 * items), her Liked songs, found on, then key/BPM for the recordings that have none. Sync 2 (syncOne) does the same
 * for one playlist, without Liked songs: the reload after a refused change. Every step is idempotent: an unchanged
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
        $outcomes = ['added' => 0, 'changed' => 0, 'unchanged' => 0];
        $earliest = new EarliestAddedAt();

        foreach ($this->source->playlists() as $found) {
            ++$outcomes[$this->playlist($user, $found, $earliest)];
        }

        $likedSongs = $this->source->likedSongs();
        foreach ($likedSongs as $track) {
            $earliest->add($this->recordings->resolve($track), $track->addedAt);
        }
        $this->likedSongs->replace($user, $likedSongs);
        $this->foundOn->recordEarliest($user, $earliest->byRecording());

        return new SyncReport($outcomes['added'], $outcomes['changed'], $outcomes['unchanged'], \count($likedSongs),
            $this->audioFeatures->fillMissing($user));
    }

    /** Asks the source for the playlist's snapshot first, and for the rest only when it changed. */
    public function syncOne(UserId $user, PlaylistReference $reference): void
    {
        $indexed = $this->playlists->byReference($user, $reference);
        if (null !== $indexed && $indexed->snapshot()->equals($this->source->snapshotOf($reference))) {
            return;
        }

        $earliest = new EarliestAddedAt();
        foreach ($this->source->playlists() as $found) {
            if ($found->reference->source === $reference->source && $found->reference->externalId === $reference->externalId) {
                $this->playlist($user, $found, $earliest);
            }
        }
        $this->foundOn->recordEarliest($user, $earliest->byRecording());
        $this->audioFeatures->fillMissing($user);
    }

    /** @return 'added'|'changed'|'unchanged' */
    private function playlist(UserId $user, SourcePlaylist $found, EarliestAddedAt $earliest): string
    {
        $indexed = $this->playlists->byReference($user, $found->reference);
        if (null !== $indexed && $indexed->snapshot()->equals($found->snapshot)) {
            return 'unchanged';
        }

        $items = $this->items($found, $earliest);
        if (null === $indexed) {
            $this->playlists->save(Playlist::fromSource($this->playlists->nextId(), $user, $found->reference, $found->name,
                $found->snapshot, $found->editable, $found->itemsKnown, $found->trackCount, $items));

            return 'added';
        }
        $indexed->replacedBySource($found->name, $found->snapshot, $found->editable, $found->itemsKnown, $found->trackCount, $items);
        $this->playlists->save($indexed);

        return 'changed';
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
