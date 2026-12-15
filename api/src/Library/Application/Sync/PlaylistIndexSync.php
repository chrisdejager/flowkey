<?php

declare(strict_types=1);

namespace App\Library\Application\Sync;

use App\Library\Application\Port\ItemsNotReadable;
use App\Library\Application\Port\MusicSource;
use App\Library\Application\Port\SourcePlaylist;
use App\Library\Application\Port\SourceTrack;
use App\Library\Domain\Playlist\Playlist;
use App\Library\Domain\Playlist\PlaylistItem;
use App\Library\Domain\Playlist\PlaylistRepository;
use App\Library\Domain\PlaylistReference;
use App\Library\Domain\Position;
use App\Shared\Application\Transaction;
use App\Shared\Domain\UserId;
use Psr\Log\LoggerInterface;
use Psr\Log\LogLevel;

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
        private Transaction $transaction,
        private UnitOfWork $unitOfWork,
        private LoggerInterface $logger,
    ) {
    }

    public function syncAll(UserId $user): SyncReport
    {
        $outcomes = ['added' => 0, 'changed' => 0, 'unchanged' => 0];

        $found = $this->source->playlists();
        $total = \count($found);
        foreach ($found as $n => $playlist) {
            $started = hrtime(true);
            $outcome = $this->playlist($user, $playlist);
            ++$outcomes[$outcome];
            // The index of a long run holds only what the tracker needs for the next playlist.
            $this->unitOfWork->clear();
            $this->logger->log('unchanged' === $outcome ? LogLevel::DEBUG : LogLevel::INFO, 'index.playlist_synced', [
                'n' => $n + 1,
                'total' => $total,
                'playlist' => $playlist->reference->externalId, // never her title in the logs (2026-12-10)
                'outcome' => $outcome,
                'ms' => (int) ((hrtime(true) - $started) / 1_000_000),
            ]);
        }

        $started = hrtime(true);
        $likedSongs = $this->source->likedSongs();
        $this->transaction->run(function () use ($user, $likedSongs): void {
            $earliest = new EarliestAddedAt();
            foreach ($this->recordings->resolveAll($likedSongs) as $n => $recording) {
                $earliest->add($recording, $likedSongs[$n]->addedAt);
            }
            $this->likedSongs->replace($user, $likedSongs);
            $this->foundOn->recordEarliest($user, $earliest->byRecording());
        });
        $this->logger->info('index.liked_songs_synced', ['count' => \count($likedSongs), 'ms' => (int) ((hrtime(true) - $started) / 1_000_000)]);

        $started = hrtime(true);
        $lookedUp = $this->audioFeatures->fillMissing($user);
        $this->logger->info('index.audio_features_filled', ['count' => $lookedUp, 'ms' => (int) ((hrtime(true) - $started) / 1_000_000)]);

        return new SyncReport($outcomes['added'], $outcomes['changed'], $outcomes['unchanged'], \count($likedSongs), $lookedUp);
    }

    /** Asks the source for the playlist's snapshot first, and for the rest only when it changed. */
    public function syncOne(UserId $user, PlaylistReference $reference): void
    {
        $indexed = $this->playlists->byReference($user, $reference);
        if (null !== $indexed && $indexed->snapshot()->equals($this->source->snapshotOf($reference))) {
            return;
        }

        foreach ($this->source->playlists() as $found) {
            if ($found->reference->source === $reference->source && $found->reference->externalId === $reference->externalId) {
                $this->playlist($user, $found);
            }
        }
        $this->audioFeatures->fillMissing($user);
    }

    /**
     * One transaction per playlist: its new recordings, the playlist with its items and found on commit together, so a
     * run that stops halfway has whole playlists or none, and the next run picks up where it was.
     *
     * @return 'added'|'changed'|'unchanged'
     */
    private function playlist(UserId $user, SourcePlaylist $found): string
    {
        $indexed = $this->playlists->byReference($user, $found->reference);
        if (null !== $indexed && $indexed->snapshot()->equals($found->snapshot)) {
            return 'unchanged';
        }

        // Read before the transaction: a call to the source may refresh her login, which commits on its own.
        $tracks = $this->sourceItems($found);

        return $this->transaction->run(function () use ($user, $found, $indexed, $tracks): string {
            $earliest = new EarliestAddedAt();
            $items = null === $tracks ? [] : $this->items($tracks, $earliest);
            $itemsKnown = $found->itemsKnown && null !== $tracks;
            $this->foundOn->recordEarliest($user, $earliest->byRecording());
            if (null === $indexed) {
                $this->playlists->save(Playlist::fromSource($this->playlists->nextId(), $user, $found->reference, $found->name,
                    $found->snapshot, $found->editable, $itemsKnown, $found->trackCount, $items));

                return 'added';
            }
            $indexed->replacedBySource($found->name, $found->snapshot, $found->editable, $itemsKnown, $found->trackCount, $items);
            $this->playlists->save($indexed);

            return 'changed';
        });
    }

    /** @return list<SourceTrack>|null null when the source keeps the items closed; empty when they are not known */
    private function sourceItems(SourcePlaylist $playlist): ?array
    {
        try {
            return $this->source->items($playlist->reference);
        } catch (ItemsNotReadable) {
            return null;
        }
    }

    /**
     * @param list<SourceTrack> $tracks
     *
     * @return list<PlaylistItem>
     */
    private function items(array $tracks, EarliestAddedAt $earliest): array
    {
        $items = [];
        foreach ($this->recordings->resolveAll($tracks) as $position => $recording) {
            $track = $tracks[$position];
            $earliest->add($recording, $track->addedAt);
            $items[] = new PlaylistItem(new Position($position), $track->reference, $track->addedAt);
        }

        return $items;
    }
}
