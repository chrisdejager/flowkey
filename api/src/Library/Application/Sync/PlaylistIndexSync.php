<?php

declare(strict_types=1);

namespace App\Library\Application\Sync;

use App\Library\Application\Port\ItemsNotReadable;
use App\Library\Application\Port\MusicSource;
use App\Library\Application\Port\Sleeper;
use App\Library\Application\Port\SourcePlaylist;
use App\Library\Application\Port\SourceTrack;
use App\Library\Domain\Playlist\Playlist;
use App\Library\Domain\Playlist\PlaylistItem;
use App\Library\Domain\Playlist\PlaylistRepository;
use App\Library\Domain\PlaylistReference;
use App\Library\Domain\Position;
use App\Shared\Application\SourceBusy;
use App\Shared\Application\Transaction;
use App\Shared\Domain\UserId;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\LogLevel;

/**
 * Sync 1 brings the index in line with the source: the playlists whose snapshot changed (with their items), her Liked
 * songs, found on, then key/BPM for the recordings that have none. The worker reads it in steps (readStep), so a read
 * of a big library reports its progress and a deploy waits for one step at most; syncAll reads it in one go. Sync 2
 * (syncOne) does the same for one playlist, without Liked songs: the reload after a refused change. Every step is
 * idempotent: an unchanged snapshot is skipped, found on only moves earlier and a recording with a key/BPM status is
 * not looked up again, so a second run changes nothing, and a next step goes on where the last one stopped.
 *
 * A read waits out a busy source (its Retry-After, at most MAX_WAITS times per call and never longer than
 * MAX_WAIT_SECONDS at once) before it gives up; syncOne, which runs in her request, does not wait.
 */
final readonly class PlaylistIndexSync
{
    public const int MAX_WAITS = 3;
    public const int MAX_WAIT_SECONDS = 60;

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
        private ClockInterface $clock,
        private Sleeper $sleeper,
    ) {
    }

    /** A whole read in one go: the console's foreground read. */
    public function syncAll(UserId $user): SyncReport
    {
        $report = $this->read($user, new NoReadProgress(), null);
        \assert(null !== $report);

        return $report;
    }

    /**
     * One step of a library read: lists her playlists and walks them in order, past the ones that are current, reading
     * the changed ones until $until. A step stops at the deadline only once it has read something anew, after the
     * playlist it is on, so every step moves on. True when the playlists and her Liked songs are all read.
     */
    public function readStep(UserId $user, ReadProgress $progress, \DateTimeImmutable $until): bool
    {
        return null !== $this->read($user, $progress, $until);
    }

    /** @return SyncReport|null null when it stopped at $until before the end */
    private function read(UserId $user, ReadProgress $progress, ?\DateTimeImmutable $until): ?SyncReport
    {
        $outcomes = ['added' => 0, 'changed' => 0, 'unchanged' => 0];

        $found = $this->patiently(fn (): array => $this->source->playlists());
        $total = \count($found);
        $progress->listed($total);
        foreach ($found as $n => $playlist) {
            if ($this->deadlinePassed($until, $outcomes)) {
                return null;
            }
            $started = hrtime(true);
            $outcome = $this->playlist($user, $playlist, patient: true);
            ++$outcomes[$outcome];
            // The index of a long run holds only what the tracker needs for the next playlist.
            $this->unitOfWork->clear();
            $progress->playlistsRead($n + 1);
            $this->logger->log('unchanged' === $outcome ? LogLevel::DEBUG : LogLevel::INFO, 'index.playlist_synced', [
                'n' => $n + 1,
                'total' => $total,
                'playlist' => $playlist->reference->externalId, // never her title in the logs (2026-12-10)
                'outcome' => $outcome,
                'ms' => (int) ((hrtime(true) - $started) / 1_000_000),
            ]);
        }
        if ($this->deadlinePassed($until, $outcomes)) {
            return null;
        }

        $started = hrtime(true);
        $likedSongs = $this->patiently(fn (): array => $this->source->likedSongs());
        $this->transaction->run(function () use ($user, $likedSongs): void {
            $earliest = new EarliestAddedAt();
            foreach ($this->recordings->resolveAll($likedSongs) as $n => $recording) {
                $earliest->add($recording, $likedSongs[$n]->addedAt);
            }
            $this->likedSongs->replace($user, $likedSongs);
            $this->foundOn->recordEarliest($user, $earliest->byRecording());
        });
        $progress->likedSongsRead();
        $this->logger->info('index.liked_songs_synced', ['count' => \count($likedSongs), 'ms' => (int) ((hrtime(true) - $started) / 1_000_000)]);

        $started = hrtime(true);
        $lookedUp = $this->audioFeatures->fillMissing($user);
        $this->logger->info('index.audio_features_filled', ['count' => $lookedUp, 'ms' => (int) ((hrtime(true) - $started) / 1_000_000)]);

        return new SyncReport($outcomes['added'], $outcomes['changed'], $outcomes['unchanged'], \count($likedSongs), $lookedUp);
    }

    /** @param array{added: int, changed: int, unchanged: int} $outcomes */
    private function deadlinePassed(?\DateTimeImmutable $until, array $outcomes): bool
    {
        return null !== $until && $outcomes['added'] + $outcomes['changed'] > 0 && $this->clock->now() >= $until;
    }

    /**
     * Asks the source, and when it is busy waits its Retry-After and asks again, at most MAX_WAITS times; a wait longer
     * than MAX_WAIT_SECONDS is not waited out. Then SourceBusy goes on: the read fails, and the next one carries on.
     *
     * @template T
     *
     * @param \Closure(): T $ask
     *
     * @return T
     */
    private function patiently(\Closure $ask): mixed
    {
        for ($wait = 1; ; ++$wait) {
            try {
                return $ask();
            } catch (SourceBusy $busy) {
                if ($wait > self::MAX_WAITS || $busy->retryAfterSeconds > self::MAX_WAIT_SECONDS) {
                    throw $busy;
                }
                $this->logger->info('index.source_busy', ['retry_after' => $busy->retryAfterSeconds, 'wait' => $wait]);
                $this->sleeper->sleep($busy->retryAfterSeconds);
            }
        }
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
    private function playlist(UserId $user, SourcePlaylist $found, bool $patient = false): string
    {
        $indexed = $this->playlists->byReference($user, $found->reference);
        if (null !== $indexed && $indexed->snapshot()->equals($found->snapshot)) {
            return 'unchanged';
        }

        // Read before the transaction: a call to the source may refresh her login, which commits on its own.
        $tracks = $patient ? $this->patiently(fn (): ?array => $this->sourceItems($found)) : $this->sourceItems($found);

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
