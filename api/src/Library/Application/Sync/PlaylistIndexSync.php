<?php

declare(strict_types=1);

namespace App\Library\Application\Sync;

use App\Library\Application\Lookup\AudioLookupQueue;
use App\Library\Application\Port\ItemsNotReadable;
use App\Library\Application\Port\MusicSource;
use App\Library\Application\Port\OtherEntry;
use App\Library\Application\Port\PlaylistLock;
use App\Library\Application\Port\Sleeper;
use App\Library\Application\Port\SourceItems;
use App\Library\Application\Port\SourcePlaylist;
use App\Library\Application\Port\SourcePlaylistPage;
use App\Library\Application\Port\SourceTrack;
use App\Library\Domain\Playlist\Playlist;
use App\Library\Domain\Playlist\PlaylistChanged;
use App\Library\Domain\Playlist\PlaylistItem;
use App\Library\Domain\Playlist\PlaylistRepository;
use App\Library\Domain\PlaylistReference;
use App\Library\Domain\Position;
use App\Shared\Application\ReadBudgetUsed;
use App\Shared\Application\SourceBusy;
use App\Shared\Application\Transaction;
use App\Shared\Domain\UserId;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\LogLevel;

/**
 * Sync 1 brings the index in line with the source: the playlists whose snapshot changed (with their items), the DJ's
 * Liked songs, found on, then queues the key/BPM lookup for the recordings that have none (AudioLookupQueue: the worker
 * looks them up in steps of its own, LookUpAudioFeaturesHandler). A read lists the DJ's playlists once, page by page,
 * and reads the playlists of that listing (what changes in the source meanwhile, the next read sees), each taking its
 * place in that listing, the unchanged ones too (LibraryOrderStore). The worker reads in
 * steps (readStep), keeping the listing with the read, so a read of a big library reports its progress and a deploy
 * waits for one step at most; syncAll reads it in one go, its listing in memory. Sync 2
 * (syncOne) does the same for one playlist in the DJ's request, comparing its items too; ensureCurrent checks a
 * playlist right before a change. Every step is
 * idempotent: an unchanged snapshot is skipped, found on only moves earlier and a lookup on its way is not queued
 * again, so a second run changes nothing, and a next step goes on where the last one stopped.
 *
 * A read waits out a busy source (its Retry-After, at most MAX_WAITS times per call and never longer than
 * MAX_WAIT_SECONDS at once) before it gives up; syncOne and ensureCurrent, which run in the DJ's request, do not wait it out.
 */
final readonly class PlaylistIndexSync
{
    public const int MAX_WAITS = 3;
    public const int MAX_WAIT_SECONDS = 60;
    /** Spotify can take about this long to show a change in a playlist's items. */
    public const int SHOWS_LATE_SECONDS = 1;

    public function __construct(
        private MusicSource $source,
        private PlaylistRepository $playlists,
        private RecordingResolver $recordings,
        private LikedSongStore $likedSongs,
        private FoundOnStore $foundOn,
        private OtherEntryStore $otherEntries,
        private LibraryOrderStore $libraryOrder,
        private AudioLookupQueue $audioLookup,
        private Transaction $transaction,
        private UnitOfWork $unitOfWork,
        private LoggerInterface $logger,
        private ClockInterface $clock,
        private Sleeper $sleeper,
        private PlaylistLock $lock,
    ) {
    }

    /** A whole read in one go: the console's foreground read, its listing kept in memory. */
    public function syncAll(UserId $user): SyncReport
    {
        $report = $this->read($user, new InMemoryReadProgress(), null);
        \assert(null !== $report);

        return $report;
    }

    /**
     * One step of a library read: lists the DJ's playlists page by page until the listing is whole, then walks the
     * playlists of that listing from where the read got to, past the ones that are current, reading the changed ones,
     * until $until. A step stops at the deadline only once it has listed a page or read a playlist anew, after the page
     * or playlist it is on, so every step moves on. True when the playlists and the DJ's Liked songs are all read.
     */
    public function readStep(UserId $user, ReadProgress $progress, \DateTimeImmutable $until): bool
    {
        return null !== $this->read($user, $progress, $until);
    }

    /** @return SyncReport|null null when it stopped at $until before the end */
    private function read(UserId $user, ReadProgress $progress, ?\DateTimeImmutable $until): ?SyncReport
    {
        $outcomes = ['added' => 0, 'changed' => 0, 'unchanged' => 0];
        $moved = 0;

        for ($offset = $progress->listingOffset(); null !== $offset; $offset = $progress->listingOffset()) {
            if ($this->deadlinePassed($until, $moved)) {
                return null;
            }
            $started = hrtime(true);
            $page = $this->patiently(fn (): SourcePlaylistPage => $this->source->playlistPage($offset));
            $progress->listedPage($page);
            ++$moved;
            $this->logger->info('index.playlists_listed', [
                'offset' => $offset,
                'count' => \count($page->playlists),
                'total' => $page->total,
                'ms' => (int) ((hrtime(true) - $started) / 1_000_000),
            ]);
        }

        $total = $progress->playlistsTotal();
        foreach ($progress->toRead() as $n => $playlist) {
            if ($this->deadlinePassed($until, $moved)) {
                return null;
            }
            $started = hrtime(true);
            $outcome = $this->playlist($user, $playlist);
            $this->libraryOrder->place($user, $playlist->reference, $n);
            ++$outcomes[$outcome];
            if ('unchanged' !== $outcome) {
                ++$moved;
            }
            // The index of a long run holds only what the tracker needs for the next playlist.
            $this->unitOfWork->clear();
            $progress->playlistsRead($n + 1);
            $this->logger->log('unchanged' === $outcome ? LogLevel::DEBUG : LogLevel::INFO, 'index.playlist_synced', [
                'n' => $n + 1,
                'total' => $total,
                'playlist' => $playlist->reference->externalId, // never the DJ's title in the logs (2026-12-10)
                'outcome' => $outcome,
                'ms' => (int) ((hrtime(true) - $started) / 1_000_000),
            ]);
        }
        if ($this->deadlinePassed($until, $moved)) {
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

        $this->audioLookup->queue();

        return new SyncReport($outcomes['added'], $outcomes['changed'], $outcomes['unchanged'], \count($likedSongs));
    }

    /** Past $until, once this step has listed a page or read a playlist anew ($moved of them). */
    private function deadlinePassed(?\DateTimeImmutable $until, int $moved): bool
    {
        return null !== $until && $moved > 0 && $this->clock->now() >= $until;
    }

    /**
     * Asks the source, and when it is busy waits its Retry-After and asks again, at most MAX_WAITS times; a wait longer
     * than MAX_WAIT_SECONDS is not waited out, nor the reads' daily budget (ReadBudgetUsed: the read waits in the queue
     * until the window has room for a while). Then SourceBusy goes on: the read fails or waits (ReadLibraryHandler).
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
                if ($busy instanceof ReadBudgetUsed || $wait > self::MAX_WAITS || $busy->retryAfterSeconds > self::MAX_WAIT_SECONDS) {
                    throw $busy;
                }
                $this->logger->info('index.source_busy', ['retry_after' => $busy->retryAfterSeconds, 'wait' => $wait]);
                $this->sleeper->sleep($busy->retryAfterSeconds);
            }
        }
    }

    /**
     * The DJ's request to bring one indexed playlist in line with the source (on their way back to the app, the list's
     * refresh button, after a refused change): reloads it when the source's snapshot or its items differ from the
     * index. The items count too: Spotify hands out a cached snapshot for up to a minute after a change (spike 2), so a
     * change the DJ just made in Spotify can come with the old snapshot. Name and editable flag stay as indexed: the
     * next library read takes them over, as a reload of one playlist does not list the DJ's playlists. It queues the
     * key/BPM lookup also when nothing changed: tracks can still wait for one, as after a key/BPM source is turned on.
     */
    public function syncOne(Playlist $playlist): void
    {
        // The snapshot before the items: should the playlist change in between, the index holds a snapshot older than
        // its items, which the next comparison reloads, never a newer one, which a library read would skip.
        $snapshot = $this->source->snapshotOf($playlist->reference());
        $items = $this->sourceItems($playlist->reference());
        $snapshotChanged = !$playlist->snapshot()->equals($snapshot);
        $itemsChanged = !$this->matches($playlist, $items);
        if (!$snapshotChanged && !$itemsChanged) {
            $this->audioLookup->queue();

            return;
        }

        $this->index($playlist->userId(), $playlist, new SourcePlaylist($playlist->reference(), $playlist->name(), $snapshot,
            $playlist->isEditable(), true, $playlist->trackCount()), $items);
        $this->logger->info('index.playlist_reloaded', [
            'playlist' => $playlist->reference()->externalId,
            'snapshot_changed' => $snapshotChanged,
            'items_changed' => $itemsChanged,
        ]);
        $this->audioLookup->queue();
    }

    /**
     * Right before a change to the playlist in the source: its items there must be the index's, in order, as the source
     * does not guard a change by its snapshot (Spotify ignores it, spike 2). When they differ, it can be the DJ's own
     * last change that does not show yet (two quick moves), so they are read once more after SHOWS_LATE_SECONDS. When
     * they still differ, the playlist is reloaded (syncOne), so the DJ sees it as it is, and the change is refused. A
     * race between this check and the change remains; accepted for one DJ on their own set.
     *
     * @throws PlaylistChanged when the source's items differ from the index's
     */
    public function ensureCurrent(Playlist $playlist): void
    {
        if ($this->isCurrent($playlist)) {
            return;
        }
        $this->sleeper->sleep(self::SHOWS_LATE_SECONDS);
        if ($this->isCurrent($playlist)) {
            $this->logger->info('index.source_was_late', ['playlist' => $playlist->reference()->externalId]);

            return;
        }

        $this->syncOne($playlist);

        throw PlaylistChanged::inSource($playlist->id());
    }

    /**
     * Asks the source now: a moment later it can answer otherwise.
     *
     * @phpstan-impure
     */
    private function isCurrent(Playlist $playlist): bool
    {
        return $this->matches($playlist, $this->sourceItems($playlist->reference()));
    }

    /**
     * The source's items, null when they are closed, are the index's: the same tracks in order and the same other
     * entries, each at its position with its kind and name (these rows are there exactly when the playlist holds other
     * entries, so they tell that too). Together they fix every position.
     */
    private function matches(Playlist $playlist, ?SourceItems $items): bool
    {
        if (null === $items || !$playlist->itemsKnown()) {
            return null === $items && !$playlist->itemsKnown();
        }

        return array_map(static fn (PlaylistItem $item): string => $item->track()->key(), $playlist->items())
                === array_map(static fn (SourceTrack $track): string => $track->reference->key(), $items->tracks)
            && self::rows($this->otherEntries->of($playlist->id())) === self::rows($items->otherEntries);
    }

    /**
     * @param list<OtherEntry> $entries
     *
     * @return list<array{int, string, string|null, string|null}>
     */
    private static function rows(array $entries): array
    {
        return array_map(static fn (OtherEntry $entry): array => [$entry->position->value, $entry->kind->value, $entry->name, $entry->by], $entries);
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

        // Read before the transaction: a call to the source may refresh the DJ's login, which commits on its own.
        $items = $this->patiently(fn (): ?SourceItems => $this->sourceItems($found->reference));
        if (null !== $indexed) {
            return $this->index($user, $indexed, $found, $items);
        }

        // New to the index, unless the DJ is making it in Flowkey right now (CreatePlaylistHandler): then the index has
        // it by the time the lock is free, under the id their screen knows and at least as new as this listing.
        return $this->lock->adding($user, fn (): string => null === $this->playlists->byReference($user, $found->reference)
            ? $this->index($user, null, $found, $items)
            : 'unchanged');
    }

    /**
     * The playlist with the items the source handed out ($items null: closed), in one transaction with its new
     * recordings, its other entries and found on. With known items its track count is theirs, other entries included;
     * the listing's count may be older than the items.
     *
     * @return 'added'|'changed'
     */
    private function index(UserId $user, ?Playlist $indexed, SourcePlaylist $found, ?SourceItems $items): string
    {
        return $this->transaction->run(function () use ($user, $found, $indexed, $items): string {
            $earliest = new EarliestAddedAt();
            $playlistItems = null === $items ? [] : $this->items($items->tracks, $earliest);
            $itemsKnown = $found->itemsKnown && null !== $items;
            $trackCount = null === $items ? $found->trackCount : $items->entryCount();
            $otherEntries = $itemsKnown ? $items->otherEntries : [];
            $holdsOtherEntries = [] !== $otherEntries;
            $this->foundOn->recordEarliest($user, $earliest->byRecording());
            if (null === $indexed) {
                $playlist = Playlist::fromSource($this->playlists->nextId(), $user, $found->reference, $found->name,
                    $found->snapshot, $found->editable, $itemsKnown, $trackCount, $playlistItems, $holdsOtherEntries);
            } else {
                $playlist = $indexed;
                $playlist->replacedBySource($found->name, $found->snapshot, $found->editable, $itemsKnown, $trackCount, $playlistItems, $holdsOtherEntries);
            }
            $this->playlists->save($playlist);
            $this->otherEntries->replace($playlist->id(), $otherEntries);

            return null === $indexed ? 'added' : 'changed';
        });
    }

    /** @return SourceItems|null null when the source keeps the items closed */
    private function sourceItems(PlaylistReference $playlist): ?SourceItems
    {
        try {
            return $this->source->items($playlist);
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
