<?php

declare(strict_types=1);

namespace App\Library\Infrastructure\Fake;

use App\Library\Application\Port\ChangeRefused;
use App\Library\Application\Port\CreatedPlaylist;
use App\Library\Application\Port\MusicSource;
use App\Library\Application\Port\OtherEntry;
use App\Library\Application\Port\PermissionMissing;
use App\Library\Application\Port\SourceItems;
use App\Library\Application\Port\SourcePlaylist;
use App\Library\Application\Port\SourcePlaylistPage;
use App\Library\Application\Port\SourceTrack;
use App\Library\Domain\Playlist\PlaylistName;
use App\Library\Domain\PlaylistReference;
use App\Library\Domain\Position;
use App\Library\Domain\ReleaseDate;
use App\Library\Domain\SnapshotId;
use App\Library\Domain\Source;
use App\Library\Domain\TrackReference;
use App\Shared\Application\LoginNoLongerAccepted;
use App\Shared\Application\SourceBusy;
use App\Shared\Infrastructure\CallBudget;
use App\Shared\Infrastructure\CallPacer;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Clock\NativeClock;

/**
 * The music source of phase 1: a real adapter of the port, on a FakeSourceStore. Every call is logged at info
 * (fake_source.*), so a session's log shows what Spotify would have received. A change refuses what Spotify would
 * refuse (a playlist the DJ cannot edit, a position past the end, an unknown track), and the next change when a test
 * asked for it (refuseNextChange). A test can have the next change show late (showNextChangeLate), as Spotify does now
 * and then, can make it busy for one call (busyNext), as Spotify is when rate limited, or refuse the DJ's login for one
 * call (refuseLoginNext), as Spotify does once the DJ removed Flowkey's access. In its busy mode
 * (FakeSourceState::$busyUntil, switched by flowkey:fake-source:busy) every call is busy until a moment, in every
 * process, as while Spotify blocks Flowkey: a preview shows a read that waits, and the DJ's actions refused meanwhile.
 * Every call counts in the window of the source's daily quota as Spotify's calls do (CallBudget), so a library read
 * waits at the reads' ceiling on fakes too (flowkey:read-budget:fill reaches it in a preview).
 */
final class FakeMusicSource implements MusicSource
{
    private bool $refuseNext = false;
    private bool $permissionMissingNext = false;
    private bool $busyNext = false;
    private ?\DateTimeImmutable $busyUntil = null;
    private bool $refuseLoginNext = false;
    private bool $lateNext = false;
    /** @var array<string, FakePlaylist> by id: the playlist as it was before a change that shows late */
    private array $beforeLate = [];

    public function __construct(
        private readonly FakeSourceStore $store,
        private readonly LoggerInterface $logger,
        private readonly ClockInterface $clock = new NativeClock(),
        /** As many as Spotify hands out per page; tests list in smaller pages. */
        private readonly int $playlistsPerPage = 50,
        /**
         * Paces the calls of a library read (playlists, items, Liked songs) as SpotifyApi paces its own: on the worker
         * at FAKE_SOURCE_CALL_INTERVAL_MS (0 but in `make e2e`, whose first login watches a read that takes a while).
         */
        private readonly ?CallPacer $pacer = null,
        /** Counts every call, and holds a library read's call back at the reads' ceiling, as SpotifyApi does. */
        private readonly ?CallBudget $budget = null,
    ) {
    }

    /** Tests and the "Spotify refuses a change" scenario: the next change (create, insert, remove, move or like) throws ChangeRefused. */
    public function refuseNextChange(): void
    {
        $this->refuseNext = true;
    }

    /** Tests: the next like throws PermissionMissing, as Spotify does for a login from before Flowkey asked for it. */
    public function missPermissionNext(): void
    {
        $this->permissionMissingNext = true;
    }

    /**
     * Tests: the next call, whichever it is, throws SourceBusy, as Spotify's 429 does; with $until, as a 429 whose
     * Retry-After names that moment (SourceBusy::$retryAt).
     */
    public function busyNext(?\DateTimeImmutable $until = null): void
    {
        $this->busyNext = true;
        $this->busyUntil = $until;
    }

    /** Tests: the next call, whichever it is, throws LoginNoLongerAccepted, as Spotify's refused refresh does. */
    public function refuseLoginNext(): void
    {
        $this->refuseLoginNext = true;
    }

    /** Tests: the next change shows only from the second read of the playlist's items on, as Spotify can take a second to show one. */
    public function showNextChangeLate(): void
    {
        $this->lateNext = true;
    }

    public function playlistPage(int $offset): SourcePlaylistPage
    {
        $this->call('playlists', paced: true);
        $all = $this->store->load()->playlists;
        $playlists = array_map(static fn (FakePlaylist $playlist): SourcePlaylist => new SourcePlaylist(
            new PlaylistReference(Source::Fake, $playlist->id),
            $playlist->name,
            new SnapshotId($playlist->snapshot),
            $playlist->editable,
            true, // the fake holds the items of every playlist
            \count($playlist->items),
        ), \array_slice($all, $offset, $this->playlistsPerPage));
        $next = $offset + $this->playlistsPerPage;

        $this->logger->info('fake_source.playlists', ['offset' => $offset, 'count' => \count($playlists), 'total' => \count($all)]);

        return new SourcePlaylistPage($playlists, \count($all), $next < \count($all) ? $next : null);
    }

    public function items(PlaylistReference $playlist): SourceItems
    {
        $this->call('items', paced: true);
        self::assertOwn($playlist);
        $state = $this->store->load();
        $entries = ($this->beforeLate[$playlist->externalId] ?? $state->playlist($playlist->externalId))->items;
        unset($this->beforeLate[$playlist->externalId]);
        $otherEntries = [];
        foreach ($entries as $position => $entry) {
            if (null !== $entry->other) {
                $otherEntries[] = new OtherEntry(new Position($position), $entry->other, '' === $entry->track ? null : $entry->track, $entry->by);
            }
        }
        $items = new SourceItems($this->tracks($state, $entries), $otherEntries);

        $this->logger->info('fake_source.items', ['playlist' => $playlist->externalId, 'count' => \count($items->tracks),
            'other_entries' => \count($items->otherEntries)]);

        return $items;
    }

    public function likedSongs(): array
    {
        $this->call('liked songs', paced: true);
        $state = $this->store->load();
        $likedSongs = $this->tracks($state, $state->likedSongs);

        $this->logger->info('fake_source.liked_songs', ['count' => \count($likedSongs)]);

        return $likedSongs;
    }

    public function like(TrackReference $track, \DateTimeImmutable $at): SourceTrack
    {
        $this->call('like');
        $item = new FakeItem($track->externalId, $at->format(\DATE_ATOM));
        try {
            if ($this->permissionMissingNext) {
                $this->permissionMissingNext = false;
                throw new PermissionMissing('The fake source does not allow this, as asked (missPermissionNext).');
            }
            $state = $this->store->change(function (FakeSourceState $state) use ($track, $item): FakeSourceState {
                $this->assertNotRefused();
                self::assertHolds($state, $track);

                return $state->withLiked($item);
            });
        } catch (ChangeRefused|PermissionMissing $refused) {
            $this->logger->info('fake_source.refused', ['reason' => $refused->getMessage()]);

            throw $refused;
        }

        $this->logger->info('fake_source.like', ['track' => $track->externalId]);

        return $this->tracks($state, [$item])[0];
    }

    public function snapshotOf(PlaylistReference $playlist): SnapshotId
    {
        $this->call('snapshot');
        self::assertOwn($playlist);

        return new SnapshotId($this->store->load()->playlist($playlist->externalId)->snapshot);
    }

    public function create(PlaylistName $name): CreatedPlaylist
    {
        $this->call('create');
        $new = new FakePlaylist(bin2hex(random_bytes(11)), $name->value, true, FakePlaylist::snapshotOf([]), []);
        try {
            $this->store->change(function (FakeSourceState $state) use ($new): FakeSourceState {
                $this->assertMayChange($new);

                return $state->withNewPlaylist($new);
            });
        } catch (ChangeRefused $refused) {
            $this->logger->info('fake_source.refused', ['reason' => $refused->getMessage()]);

            throw $refused;
        }

        // Never its name in the logs (2026-12-10).
        $this->logger->info('fake_source.create', ['playlist' => $new->id, 'snapshot' => $new->snapshot]);

        return new CreatedPlaylist(new PlaylistReference(Source::Fake, $new->id), new SnapshotId($new->snapshot));
    }

    public function insert(PlaylistReference $playlist, Position $at, TrackReference $track): SnapshotId
    {
        $this->call('insert');
        self::assertOwn($playlist);
        try {
            $state = $this->store->change(function (FakeSourceState $state) use ($playlist, $at, $track): FakeSourceState {
                $this->assertAccepts($state, $state->playlist($playlist->externalId), $at, $track);

                return $state->withPlaylist($state->playlist($playlist->externalId)
                    ->withInserted($at->value, new FakeItem($track->externalId, new \DateTimeImmutable()->format(\DATE_ATOM))));
            });
        } catch (ChangeRefused $refused) {
            $this->logger->info('fake_source.refused', ['playlist' => $playlist->externalId, 'reason' => $refused->getMessage()]);

            throw $refused;
        }
        $snapshot = $state->playlist($playlist->externalId)->snapshot;

        $this->logger->info('fake_source.insert', ['playlist' => $playlist->externalId, 'position' => $at->value, 'track' => $track->externalId,
            'snapshot' => $snapshot]);

        return new SnapshotId($snapshot);
    }

    public function remove(PlaylistReference $playlist, Position $at, TrackReference $track, SnapshotId $expected): SnapshotId
    {
        $this->call('remove');
        self::assertOwn($playlist);
        try {
            $state = $this->store->change(function (FakeSourceState $state) use ($playlist, $at, $track, $expected): FakeSourceState {
                $current = $state->playlist($playlist->externalId);
                $this->assertAcceptsRemoval($current, $at, $track, $expected);

                return $state->withPlaylist($current->withoutItemAt($at->value));
            });
        } catch (ChangeRefused $refused) {
            $this->logger->info('fake_source.refused', ['playlist' => $playlist->externalId, 'reason' => $refused->getMessage()]);

            throw $refused;
        }
        $snapshot = $state->playlist($playlist->externalId)->snapshot;

        $this->logger->info('fake_source.remove', ['playlist' => $playlist->externalId, 'position' => $at->value, 'track' => $track->externalId,
            'snapshot' => $snapshot]);

        return new SnapshotId($snapshot);
    }

    public function move(PlaylistReference $playlist, Position $from, Position $to): SnapshotId
    {
        $this->call('move');
        self::assertOwn($playlist);
        try {
            $state = $this->store->change(function (FakeSourceState $state) use ($playlist, $from, $to): FakeSourceState {
                $current = $state->playlist($playlist->externalId);
                $this->assertMayChange($current);
                $count = \count($current->items);
                if (max($from->value, $to->value) >= $count) {
                    throw new ChangeRefused(\sprintf('Playlist %s has %d items, no move from %d to %d.', $current->id, $count, $from->value, $to->value));
                }

                return $state->withPlaylist($current->withMoved($from->value, $to->value));
            });
        } catch (ChangeRefused $refused) {
            $this->logger->info('fake_source.refused', ['playlist' => $playlist->externalId, 'reason' => $refused->getMessage()]);

            throw $refused;
        }
        $snapshot = $state->playlist($playlist->externalId)->snapshot;

        $this->logger->info('fake_source.move', ['playlist' => $playlist->externalId, 'from' => $from->value, 'to' => $to->value, 'snapshot' => $snapshot]);

        return new SnapshotId($snapshot);
    }

    /**
     * Before every call, in SpotifyApi's order: refused as asked, held back at the reads' ceiling, paced when it is a
     * read's (playlists, items, Liked songs), counted.
     */
    private function call(string $call, bool $paced = false): void
    {
        $this->failWhenAsked();
        $this->budget?->check('fake '.$call);
        if ($paced) {
            $this->pacer?->pace();
        }
        $this->budget?->called();
    }

    /** @throws SourceBusy once after busyNext, and on every call in its busy mode */
    private function failWhenAsked(): void
    {
        if ($this->refuseLoginNext) {
            $this->refuseLoginNext = false;
            $this->logger->info('fake_source.login_refused');

            throw new LoginNoLongerAccepted('The fake source no longer accepts their login, as asked (refuseLoginNext).');
        }
        if ($this->busyNext) {
            $this->busyNext = false;
            $this->logger->info('fake_source.busy');

            $until = $this->busyUntil;

            throw new SourceBusy(null === $until ? 1 : max(1, $this->secondsUntil($until)), 'The fake source is busy, as asked (busyNext).', retryAt: $until);
        }
        $until = $this->store->load()->busyUntil;
        if (null !== $until && $until > $this->clock->now()) {
            $this->logger->info('fake_source.busy', ['until' => $until->format(\DATE_ATOM)]);

            throw new SourceBusy($this->secondsUntil($until),
                \sprintf('The fake source is busy until %s, as asked (flowkey:fake-source:busy).', $until->format(\DATE_ATOM)), retryAt: $until);
        }
    }

    /** Whole seconds from now until $until, rounded up. */
    private function secondsUntil(\DateTimeImmutable $until): int
    {
        return (int) ceil((float) $until->format('U.u') - (float) $this->clock->now()->format('U.u'));
    }

    /** @throws ChangeRefused */
    private function assertAcceptsRemoval(FakePlaylist $playlist, Position $at, TrackReference $track, SnapshotId $expected): void
    {
        $this->assertMayChange($playlist);
        if ($playlist->snapshot !== $expected->value) {
            throw new ChangeRefused(\sprintf('Playlist %s is at snapshot %s, not %s.', $playlist->id, $playlist->snapshot, $expected->value));
        }
        $item = $playlist->items[$at->value] ?? throw new ChangeRefused(
            \sprintf('Playlist %s has %d items, no item at position %d.', $playlist->id, \count($playlist->items), $at->value));
        if (Source::Fake !== $track->source || null !== $item->other || $item->track !== $track->externalId) {
            throw new ChangeRefused(\sprintf('Playlist %s holds %s at position %d, not %s.', $playlist->id, $item->track, $at->value, $track->externalId));
        }
    }

    /** @throws ChangeRefused */
    private function assertMayChange(FakePlaylist $playlist): void
    {
        $this->assertNotRefused();
        if (!$playlist->editable) {
            throw new ChangeRefused(\sprintf('Playlist %s is not theirs to change.', $playlist->id));
        }
        if ($this->lateNext) {
            $this->lateNext = false;
            $this->beforeLate[$playlist->id] = $playlist;
        }
    }

    /** @throws ChangeRefused */
    private function assertAccepts(FakeSourceState $state, FakePlaylist $playlist, Position $at, TrackReference $track): void
    {
        $this->assertMayChange($playlist);
        if ($at->value > \count($playlist->items)) {
            throw new ChangeRefused(\sprintf('Playlist %s has %d items, no position %d.', $playlist->id, \count($playlist->items), $at->value));
        }
        self::assertHolds($state, $track);
    }

    /** @throws ChangeRefused once after refuseNextChange */
    private function assertNotRefused(): void
    {
        if ($this->refuseNext) {
            $this->refuseNext = false;
            throw new ChangeRefused('The fake source refuses this change, as asked (refuseNextChange).');
        }
    }

    /** @throws ChangeRefused */
    private static function assertHolds(FakeSourceState $state, TrackReference $track): void
    {
        if (Source::Fake !== $track->source || !$state->hasTrack($track->externalId)) {
            throw new ChangeRefused(\sprintf('The fake source has no track "%s".', $track->externalId));
        }
    }

    private static function assertOwn(PlaylistReference $playlist): void
    {
        if (Source::Fake !== $playlist->source) {
            throw new \LogicException(\sprintf('The fake source has no %s playlists.', $playlist->source->value));
        }
    }

    /**
     * @param list<FakeItem> $items
     *
     * @return list<SourceTrack> other entries left out
     */
    private function tracks(FakeSourceState $state, array $items): array
    {
        return array_map(static function (FakeItem $item) use ($state): SourceTrack {
            $track = $state->track($item->track);

            return new SourceTrack(
                new TrackReference(Source::Fake, $track->id),
                $track->title,
                $track->artists,
                $track->durationMs,
                $track->isrc,
                null === $track->released ? null : ReleaseDate::fromSourceString($track->released),
                null === $item->addedAt ? null : new \DateTimeImmutable($item->addedAt),
            );
        }, array_values(array_filter($items, static fn (FakeItem $item): bool => null === $item->other)));
    }
}
