<?php

declare(strict_types=1);

namespace App\Tests\Unit\Library\Infrastructure\Fake;

use App\Library\Application\Port\ChangeRefused;
use App\Library\Application\Port\OtherEntry;
use App\Library\Application\Port\OtherEntryKind;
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
use App\Library\Infrastructure\Fake\FakeItem;
use App\Library\Infrastructure\Fake\FakeMusicSource;
use App\Library\Infrastructure\Fake\FakePlaylist;
use App\Library\Infrastructure\Fake\FakeSourceState;
use App\Library\Infrastructure\Fake\FakeTrack;
use App\Library\Infrastructure\Fake\InMemoryFakeSourceStore;
use App\Shared\Application\LoginNoLongerAccepted;
use App\Shared\Application\ReadBudgetUsed;
use App\Shared\Application\SourceBusy;
use App\Shared\Infrastructure\CallPacer;
use App\Tests\Support\FakeSource;
use App\Tests\Support\InMemorySourceCalls;
use App\Tests\Support\SleepingClock;
use App\Tests\Support\SpotifyTesting;
use Monolog\Handler\TestHandler;
use Monolog\Level;
use Monolog\Logger;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

final class FakeMusicSourceTest extends TestCase
{
    private TestHandler $log;
    private InMemoryFakeSourceStore $store;
    private FakeMusicSource $source;
    private MockClock $clock;

    protected function setUp(): void
    {
        $this->store = $store = new InMemoryFakeSourceStore();
        $store->save(new FakeSourceState(
            [
                new FakePlaylist('flowing_2025', 'Flowing 2025', true, 's1', [new FakeItem('t1', '2025-03-21T20:25:09+00:00'), new FakeItem('t2'), new FakeItem('t1', null)]),
                new FakePlaylist('afterglow', 'Afterglow', false, 's2', []),
            ],
            [
                new FakeTrack('t1', 'Warm Field', ['Ilse Dun'], 301000, 'ZZFK2510002', '2025-02', '5A', 100.88),
                FakeSource::track('t2', released: null),
            ],
            [new FakeItem('t2', '2026-10-01T08:00:00+00:00')],
        ));
        $this->log = new TestHandler();
        $this->clock = new MockClock('2026-12-19T12:00:00+00:00');
        $this->source = new FakeMusicSource($store, new Logger('test', [$this->log]), $this->clock);
    }

    #[Test]
    public function lists_the_playlists_of_its_state_as_the_fake_source_and_logs_the_call(): void
    {
        self::assertEquals(new SourcePlaylistPage([
            new SourcePlaylist(new PlaylistReference(Source::Fake, 'flowing_2025'), 'Flowing 2025', new SnapshotId('s1'), true, true, 3),
            new SourcePlaylist(new PlaylistReference(Source::Fake, 'afterglow'), 'Afterglow', new SnapshotId('s2'), false, true, 0),
        ], 2, null), $this->source->playlistPage(0));
        $this->assertLogged('fake_source.playlists', ['offset' => 0, 'count' => 2, 'total' => 2]);
    }

    #[Test]
    public function paces_the_calls_of_a_read_when_given_a_pacer_but_not_the_djs_changes(): void
    {
        $clock = new SleepingClock('2026-12-19T12:00:00+00:00');
        $source = new FakeMusicSource($this->store, new Logger('test', [$this->log]), $clock, pacer: new CallPacer($clock, 1500));
        $flowing = new PlaylistReference(Source::Fake, 'flowing_2025');

        $source->playlistPage(0);
        $source->items($flowing);
        $source->likedSongs();
        $source->snapshotOf($flowing);
        $source->insert($flowing, new Position(0), new TrackReference(Source::Fake, 't2'));

        self::assertEquals([1.5, 1.5], $clock->slept);
    }

    /** @param \Closure(FakeMusicSource): mixed $call */
    #[Test]
    #[\PHPUnit\Framework\Attributes\DataProvider('calls')]
    public function counts_every_call_in_the_window_of_the_daily_quota_as_spotify_s_calls_count(\Closure $call): void
    {
        $calls = new InMemorySourceCalls();
        $calls->record(new \DateTimeImmutable('2026-12-19T09:00:00+00:00'), new \DateTimeImmutable('2026-12-18T00:00:00+00:00'));
        $source = new FakeMusicSource($this->store, new Logger('test', [$this->log]), $this->clock, budget: SpotifyTesting::budget($calls, $this->clock, ceiling: 1));

        $call($source);

        self::assertEquals([new \DateTimeImmutable('2026-12-19T09:00:00+00:00'), $this->clock->now()], $calls->calls, 'their own call goes above the ceiling');
    }

    /** @return iterable<array{string, \Closure(FakeMusicSource): mixed}> the call as the log names it */
    public static function readCalls(): iterable
    {
        yield ['playlists', static fn (FakeMusicSource $source): mixed => $source->playlistPage(0)];
        yield ['items', static fn (FakeMusicSource $source): mixed => $source->items(self::flowing())];
        yield ['liked songs', static fn (FakeMusicSource $source): mixed => $source->likedSongs()];
    }

    /** @param \Closure(FakeMusicSource): mixed $call */
    #[Test]
    #[\PHPUnit\Framework\Attributes\DataProvider('readCalls')]
    public function a_library_read_s_call_at_the_ceiling_waits_for_room_and_is_not_counted(string $name, \Closure $call): void
    {
        $calls = new InMemorySourceCalls();
        $calls->record(new \DateTimeImmutable('2026-12-19T09:00:00+00:00'), new \DateTimeImmutable('2026-12-18T00:00:00+00:00'));
        $source = new FakeMusicSource($this->store, new Logger('test', [$this->log]), $this->clock,
            budget: SpotifyTesting::budget($calls, $this->clock, libraryRead: true, ceiling: 1));

        try {
            $call($source);
            self::fail('A read at the ceiling should wait.');
        } catch (ReadBudgetUsed $used) {
            self::assertEquals(new \DateTimeImmutable('2026-12-20T09:00:00+00:00'), $used->retryAt);
            self::assertStringContainsString(": fake {$name} is not sent until", $used->getMessage());
        }

        self::assertCount(1, $calls->calls);
        self::assertSame([], array_values(array_filter($this->log->getRecords(), static fn ($record): bool => str_starts_with($record->message, 'fake_source.'))));
    }

    #[Test]
    public function lists_its_playlists_a_page_at_a_time_from_an_offset(): void
    {
        $playlists = array_map(static fn (int $n): FakePlaylist => new FakePlaylist('p'.$n, 'P'.$n, true, 's1', []), range(1, 5));
        $this->store->save(new FakeSourceState($playlists, [], []));
        $source = new FakeMusicSource($this->store, new Logger('test', [$this->log]), $this->clock, playlistsPerPage: 2);

        $pages = [$source->playlistPage(0), $source->playlistPage(2), $source->playlistPage(4)];

        self::assertSame([['p1', 'p2'], ['p3', 'p4'], ['p5']], array_map(static fn (SourcePlaylistPage $page): array => array_map(
            static fn (SourcePlaylist $playlist): string => $playlist->reference->externalId, $page->playlists), $pages));
        self::assertSame([[5, 2], [5, 4], [5, null]], array_map(static fn (SourcePlaylistPage $page): array => [$page->total, $page->nextOffset], $pages));
        self::assertEquals(new SourcePlaylistPage([], 5, null), $source->playlistPage(5), 'past the end: an empty last page');
        $this->assertLogged('fake_source.playlists', ['offset' => 2, 'count' => 2, 'total' => 5]);

        $this->store->save(new FakeSourceState(\array_slice($playlists, 0, 4), [], []));
        self::assertNull($source->playlistPage(2)->nextOffset, 'a full page that ends with their last playlist is the last');
    }

    #[Test]
    public function fifty_playlists_make_a_page_unless_told_otherwise(): void
    {
        $playlists = array_map(static fn (int $n): FakePlaylist => new FakePlaylist('p'.$n, 'P'.$n, true, 's1', []), range(1, 51));
        $this->store->save(new FakeSourceState($playlists, [], []));

        $page = $this->source->playlistPage(0);

        self::assertSame([50, 50], [\count($page->playlists), $page->nextOffset]);
        self::assertSame(['p51'], array_map(static fn (SourcePlaylist $playlist): string => $playlist->reference->externalId, $this->source->playlistPage(50)->playlists));
    }

    #[Test]
    public function hands_out_the_items_of_a_playlist_in_order_with_their_details(): void
    {
        $items = $this->source->items(new PlaylistReference(Source::Fake, 'flowing_2025'));

        self::assertEquals([
            new SourceTrack(new TrackReference(Source::Fake, 't1'), 'Warm Field', ['Ilse Dun'], 301000, 'ZZFK2510002',
                ReleaseDate::fromSourceString('2025-02'), new \DateTimeImmutable('2025-03-21T20:25:09+00:00')),
            new SourceTrack(new TrackReference(Source::Fake, 't2'), 't2', ['Ilse Dun'], 200000, null, null, null),
            new SourceTrack(new TrackReference(Source::Fake, 't1'), 'Warm Field', ['Ilse Dun'], 301000, 'ZZFK2510002',
                ReleaseDate::fromSourceString('2025-02'), null),
        ], $items->tracks);
        self::assertSame([], $items->otherEntries);
        $this->assertLogged('fake_source.items', ['playlist' => 'flowing_2025', 'count' => 3, 'other_entries' => 0]);
    }

    #[Test]
    public function an_other_entry_holds_a_position_but_is_no_track_of_the_source(): void
    {
        $this->store->save(new FakeSourceState(
            [new FakePlaylist('set', 'Set', true, 's1', [new FakeItem('t1'), FakeItem::localFile('Intro.mp3'), new FakeItem('t2'),
                FakeItem::episode('Breathwork 12', 'The Slow Show'), FakeItem::unavailable()])],
            $this->store->load()->tracks,
            [FakeItem::localFile('Liked.mp3'), new FakeItem('t2')],
        ));
        $set = new PlaylistReference(Source::Fake, 'set');

        $items = $this->source->items($set);

        self::assertSame(['t1', 't2'], array_map(static fn (SourceTrack $track): string => $track->reference->externalId, $items->tracks));
        self::assertEquals([new OtherEntry(new Position(1), OtherEntryKind::LocalFile, 'Intro.mp3', null),
            new OtherEntry(new Position(3), OtherEntryKind::Episode, 'Breathwork 12', 'The Slow Show'),
            new OtherEntry(new Position(4), OtherEntryKind::Unavailable, null, null)], $items->otherEntries);
        $this->assertLogged('fake_source.items', ['playlist' => 'set', 'count' => 2, 'other_entries' => 3]);
        self::assertSame(['t2'], array_map(static fn (SourceTrack $track): string => $track->reference->externalId, $this->source->likedSongs()));
        try {
            $this->source->remove($set, new Position(1), new TrackReference(Source::Fake, 'Intro.mp3'), new SnapshotId('s1'));
            self::fail('A local file is no track to remove by its name.');
        } catch (ChangeRefused $refused) {
            self::assertSame('Playlist set holds Intro.mp3 at position 1, not Intro.mp3.', $refused->getMessage());
        }
        $this->source->remove($set, new Position(2), new TrackReference(Source::Fake, 't2'), new SnapshotId('s1'));
        self::assertSame(['t1', 'Intro.mp3', 'Breathwork 12', ''], array_map(static fn (FakeItem $item): string => $item->track, $this->store->load()->playlist('set')->items),
            'positions count the local file, as Spotify\'s do');
    }

    #[Test]
    public function hands_out_the_liked_songs(): void
    {
        $state = $this->store->load();
        $this->store->save(new FakeSourceState($state->playlists, $state->tracks, [...$state->likedSongs, new FakeItem('t1')]));

        self::assertEquals([
            new SourceTrack(new TrackReference(Source::Fake, 't2'), 't2', ['Ilse Dun'], 200000, null, null, new \DateTimeImmutable('2026-10-01T08:00:00+00:00')),
            new SourceTrack(new TrackReference(Source::Fake, 't1'), 'Warm Field', ['Ilse Dun'], 301000, 'ZZFK2510002', ReleaseDate::fromSourceString('2025-02'), null),
        ], $this->source->likedSongs());
        $this->assertLogged('fake_source.liked_songs', ['count' => 2]);
    }

    /** @return iterable<string, array{\Closure(FakeMusicSource, PlaylistReference): mixed}> */
    public static function callsOnAPlaylist(): iterable
    {
        yield 'items' => [static fn (FakeMusicSource $source, PlaylistReference $playlist): mixed => $source->items($playlist)];
        yield 'snapshot' => [static fn (FakeMusicSource $source, PlaylistReference $playlist): mixed => $source->snapshotOf($playlist)];
        yield 'insert' => [static fn (FakeMusicSource $source, PlaylistReference $playlist): mixed => $source->insert($playlist, new Position(0), new TrackReference(Source::Fake, 't1'))];
        yield 'remove' => [static fn (FakeMusicSource $source, PlaylistReference $playlist): mixed => $source->remove($playlist, new Position(0), new TrackReference(Source::Fake, 't1'), new SnapshotId('s1'))];
        yield 'move' => [static fn (FakeMusicSource $source, PlaylistReference $playlist): mixed => $source->move($playlist, new Position(0), new Position(1))];
    }

    /** @param \Closure(FakeMusicSource, PlaylistReference): mixed $call */
    #[Test]
    #[\PHPUnit\Framework\Attributes\DataProvider('callsOnAPlaylist')]
    public function reads_and_changes_no_playlist_of_another_source(\Closure $call): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('The fake source has no spotify playlists.');

        $call($this->source, new PlaylistReference(Source::Spotify, 'flowing_2025'));
    }

    #[Test]
    public function create_makes_an_empty_playlist_on_top_that_the_dj_may_change(): void
    {
        $this->store->change(static fn (FakeSourceState $state): FakeSourceState => $state->withBusyUntil(new \DateTimeImmutable('2026-12-19T11:00:00+00:00')));
        $before = $this->store->load();

        $created = $this->source->create(new PlaylistName('Friday'));

        $listed = $this->source->playlistPage(0)->playlists;
        self::assertEquals(new SourcePlaylist($created->reference, 'Friday', $created->snapshot, true, true, 0), $listed[0]);
        self::assertSame(['Friday', 'Flowing 2025', 'Afterglow'], array_map(static fn (SourcePlaylist $playlist): string => $playlist->name, $listed));
        self::assertEquals([$before->tracks, $before->likedSongs, $before->busyUntil],
            [$this->store->load()->tracks, $this->store->load()->likedSongs, $this->store->load()->busyUntil], 'nothing else changed');
        self::assertEquals($created->snapshot, $this->source->snapshotOf($created->reference));
        self::assertSame([], $this->source->items($created->reference)->tracks);
        $this->assertLogged('fake_source.create', ['playlist' => $created->reference->externalId, 'snapshot' => $created->snapshot->value]);

        $this->source->insert($created->reference, new Position(0), new TrackReference(Source::Fake, 't2'));
        self::assertCount(1, $this->source->items($created->reference)->tracks);
    }

    #[Test]
    public function creating_twice_makes_two_playlists_as_spotify_does(): void
    {
        $first = $this->source->create(new PlaylistName('Friday'));
        $second = $this->source->create(new PlaylistName('Friday'));

        self::assertNotSame($first->reference->externalId, $second->reference->externalId);
        self::assertMatchesRegularExpression('/^[0-9a-f]{22}$/', $first->reference->externalId, 'as long as an id of Spotify');
        self::assertCount(4, $this->store->load()->playlists);
    }

    #[Test]
    public function a_refused_create_makes_nothing(): void
    {
        $state = $this->store->load();
        $this->source->refuseNextChange();

        try {
            $this->source->create(new PlaylistName('Friday'));
            self::fail('accepted');
        } catch (ChangeRefused $refused) {
            self::assertSame('The fake source refuses this change, as asked (refuseNextChange).', $refused->getMessage());
        }

        self::assertSame($state, $this->store->load());
        $this->assertLogged('fake_source.refused', ['reason' => $refused->getMessage()]);
        self::assertStringNotContainsString('Friday', json_encode($this->log->getRecords(), \JSON_THROW_ON_ERROR));
    }

    #[Test]
    public function insert_changes_the_snapshot_and_the_order(): void
    {
        $before = new \DateTimeImmutable('-1 second');

        $snapshot = $this->source->insert(self::flowing(), new Position(1), new TrackReference(Source::Fake, 't2'));

        $playlist = $this->store->load()->playlist('flowing_2025');
        self::assertSame(['t1', 't2', 't2', 't1'], array_map(static fn (FakeItem $item): string => $item->track, $playlist->items));
        self::assertSame($playlist->snapshot, $snapshot->value);
        self::assertNotSame('s1', $snapshot->value);
        self::assertSame(FakePlaylist::snapshotOf($playlist->items), $snapshot->value, 'the same rule as the import');
        self::assertEquals($snapshot, $this->source->snapshotOf(self::flowing()));
        $addedAt = new \DateTimeImmutable((string) $playlist->items[1]->addedAt);
        self::assertGreaterThanOrEqual($before, $addedAt);
        self::assertLessThanOrEqual(new \DateTimeImmutable('+1 second'), $addedAt);
        self::assertSame('2025-03-21T20:25:09+00:00', $playlist->items[0]->addedAt, 'the others keep theirs');
        self::assertSame('afterglow', $this->store->load()->playlists[1]->id, 'the other playlists stay where they are');
        $this->assertLogged('fake_source.insert', ['playlist' => 'flowing_2025', 'position' => 1, 'track' => 't2', 'snapshot' => $snapshot->value]);
    }

    #[Test]
    public function insert_at_the_end(): void
    {
        $this->source->insert(self::flowing(), new Position(3), new TrackReference(Source::Fake, 't2'));

        self::assertSame(['t1', 't2', 't1', 't2'], array_map(static fn (FakeItem $item): string => $item->track, $this->store->load()->playlist('flowing_2025')->items));
    }

    #[Test]
    public function refused_change_leaves_state_untouched(): void
    {
        $state = $this->store->load();
        $this->source->refuseNextChange();

        try {
            $this->source->insert(self::flowing(), new Position(0), new TrackReference(Source::Fake, 't2'));
            self::fail('accepted');
        } catch (ChangeRefused $refused) {
            self::assertSame('The fake source refuses this change, as asked (refuseNextChange).', $refused->getMessage());
        }

        self::assertSame($state, $this->store->load());
        $this->assertLogged('fake_source.refused', ['playlist' => 'flowing_2025', 'reason' => $refused->getMessage()]);
        $this->source->insert(self::flowing(), new Position(0), new TrackReference(Source::Fake, 't2'));
        self::assertCount(4, $this->store->load()->playlist('flowing_2025')->items, 'only the next change is refused');
    }

    /** @return iterable<string, array{string, int, string, string}> */
    public static function changesSpotifyRefuses(): iterable
    {
        yield 'a playlist the DJ cannot edit' => ['afterglow', 0, 't1', 'Playlist afterglow is not theirs to change.'];
        yield 'a position past the end' => ['flowing_2025', 4, 't1', 'Playlist flowing_2025 has 3 items, no position 4.'];
        yield 'a track it does not know' => ['flowing_2025', 0, 't7', 'The fake source has no track "t7".'];
    }

    #[Test]
    #[\PHPUnit\Framework\Attributes\DataProvider('changesSpotifyRefuses')]
    public function refuses_what_spotify_would_refuse(string $playlist, int $at, string $track, string $reason): void
    {
        $state = $this->store->load();

        try {
            $this->source->insert(new PlaylistReference(Source::Fake, $playlist), new Position($at), new TrackReference(Source::Fake, $track));
            self::fail('accepted');
        } catch (ChangeRefused $refused) {
            self::assertSame($reason, $refused->getMessage());
        }
        self::assertSame($state, $this->store->load());
    }

    #[Test]
    public function refuses_a_track_of_another_source(): void
    {
        $this->expectException(ChangeRefused::class);
        $this->expectExceptionMessage('The fake source has no track "t1".');

        $this->source->insert(self::flowing(), new Position(0), new TrackReference(Source::Spotify, 't1'));
    }

    #[Test]
    public function remove_takes_only_the_item_at_position(): void
    {
        $snapshot = $this->source->remove(self::flowing(), new Position(2), new TrackReference(Source::Fake, 't1'), new SnapshotId('s1'));

        $playlist = $this->store->load()->playlist('flowing_2025');
        self::assertSame(['t1', 't2'], array_map(static fn (FakeItem $item): string => $item->track, $playlist->items), 'the other t1 stays');
        self::assertSame($playlist->snapshot, $snapshot->value);
        self::assertNotSame('s1', $snapshot->value);
        self::assertSame(FakePlaylist::snapshotOf($playlist->items), $snapshot->value, 'the same rule as the import');
        self::assertSame('2025-03-21T20:25:09+00:00', $playlist->items[0]->addedAt, 'the others keep theirs');
        self::assertSame('afterglow', $this->store->load()->playlists[1]->id, 'the other playlists stay where they are');
        $this->assertLogged('fake_source.remove', ['playlist' => 'flowing_2025', 'position' => 2, 'track' => 't1', 'snapshot' => $snapshot->value]);
    }

    /** @return iterable<string, array{string, int, string, string, string}> */
    public static function removalsSpotifyRefuses(): iterable
    {
        yield 'a playlist the DJ cannot edit' => ['afterglow', 0, 't1', 's2', 'Playlist afterglow is not theirs to change.'];
        yield 'a position past the end' => ['flowing_2025', 3, 't1', 's1', 'Playlist flowing_2025 has 3 items, no item at position 3.'];
        yield 'another track at that position' => ['flowing_2025', 1, 't1', 's1', 'Playlist flowing_2025 holds t2 at position 1, not t1.'];
        yield 'another snapshot' => ['flowing_2025', 0, 't1', 's0', 'Playlist flowing_2025 is at snapshot s1, not s0.'];
    }

    #[Test]
    #[\PHPUnit\Framework\Attributes\DataProvider('removalsSpotifyRefuses')]
    public function refuses_a_removal_spotify_would_refuse(string $playlist, int $at, string $track, string $snapshot, string $reason): void
    {
        $state = $this->store->load();

        try {
            $this->source->remove(new PlaylistReference(Source::Fake, $playlist), new Position($at), new TrackReference(Source::Fake, $track), new SnapshotId($snapshot));
            self::fail('accepted');
        } catch (ChangeRefused $refused) {
            self::assertSame($reason, $refused->getMessage());
        }
        self::assertSame($state, $this->store->load());
        $this->assertLogged('fake_source.refused', ['playlist' => $playlist, 'reason' => $reason]);
    }

    #[Test]
    public function refuses_the_next_removal_when_asked(): void
    {
        $this->source->refuseNextChange();

        $this->expectException(ChangeRefused::class);
        $this->source->remove(self::flowing(), new Position(0), new TrackReference(Source::Fake, 't1'), new SnapshotId('s1'));
    }

    /** @return iterable<string, array{int, int, list<string>}> */
    public static function moves(): iterable
    {
        yield 'up' => [2, 1, ['t1', 't3', 't2', 't4']];
        yield 'down' => [0, 2, ['t2', 't3', 't1', 't4']];
        yield 'to the first place' => [3, 0, ['t4', 't1', 't2', 't3']];
        yield 'to the last place' => [0, 3, ['t2', 't3', 't4', 't1']];
    }

    /** @param list<string> $order */
    #[Test]
    #[\PHPUnit\Framework\Attributes\DataProvider('moves')]
    public function move_puts_the_one_entry_at_its_new_place(int $from, int $to, array $order): void
    {
        $items = array_map(static fn (int $n): FakeItem => new FakeItem('t'.$n, '2025-03-21T20:25:0'.$n.'+00:00'), [1, 2, 3, 4]);
        $this->store->change(static fn (FakeSourceState $state): FakeSourceState => $state->withPlaylist(new FakePlaylist('flowing_2025', 'Flowing 2025', true, 's1', $items)));

        $snapshot = $this->source->move(self::flowing(), new Position($from), new Position($to));

        $playlist = $this->store->load()->playlist('flowing_2025');
        self::assertSame($order, array_map(static fn (FakeItem $item): string => $item->track, $playlist->items));
        self::assertSame($items[$from]->addedAt, $playlist->items[$to]->addedAt, 'it keeps its added at, as on Spotify (spike)');
        self::assertSame([FakePlaylist::snapshotOf($playlist->items), $snapshot->value], [$snapshot->value, $playlist->snapshot]);
        self::assertSame(['Flowing 2025', true], [$playlist->name, $playlist->editable]);
        self::assertSame('afterglow', $this->store->load()->playlists[1]->id, 'the other playlists stay where they are');
        $this->assertLogged('fake_source.move', ['playlist' => 'flowing_2025', 'from' => $from, 'to' => $to, 'snapshot' => $snapshot->value]);
    }

    #[Test]
    public function shows_the_next_change_one_read_late_when_asked(): void
    {
        $tracks = fn (): array => array_map(static fn (SourceTrack $track): string => $track->reference->externalId, $this->source->items(self::flowing())->tracks);
        $before = $tracks();
        $this->source->showNextChangeLate();

        $this->source->move(self::flowing(), new Position(0), new Position(1));
        self::assertSame($before, $tracks());
        $moved = $tracks();
        self::assertSame([$before[1], $before[0]], \array_slice($moved, 0, 2));

        $this->source->move(self::flowing(), new Position(0), new Position(1));
        self::assertSame($before, $tracks(), 'only the one change');
    }

    /** @return iterable<string, array{string, int, int, string}> */
    public static function movesSpotifyRefuses(): iterable
    {
        yield 'a playlist the DJ cannot edit' => ['afterglow', 0, 0, 'Playlist afterglow is not theirs to change.'];
        yield 'from past the end' => ['flowing_2025', 3, 0, 'Playlist flowing_2025 has 3 items, no move from 3 to 0.'];
        yield 'to past the end' => ['flowing_2025', 0, 3, 'Playlist flowing_2025 has 3 items, no move from 0 to 3.'];
    }

    #[Test]
    #[\PHPUnit\Framework\Attributes\DataProvider('movesSpotifyRefuses')]
    public function refuses_a_move_spotify_would_refuse(string $playlist, int $from, int $to, string $reason): void
    {
        $state = $this->store->load();

        try {
            $this->source->move(new PlaylistReference(Source::Fake, $playlist), new Position($from), new Position($to));
            self::fail('accepted');
        } catch (ChangeRefused $refused) {
            self::assertSame($reason, $refused->getMessage());
        }
        self::assertSame($state, $this->store->load());
        $this->assertLogged('fake_source.refused', ['playlist' => $playlist, 'reason' => $reason]);
    }

    /** @return iterable<string, array{\Closure(FakeMusicSource): mixed}> */
    public static function calls(): iterable
    {
        yield 'playlists' => [static fn (FakeMusicSource $source): mixed => $source->playlistPage(0)];
        yield 'items' => [static fn (FakeMusicSource $source): mixed => $source->items(self::flowing())];
        yield 'liked songs' => [static fn (FakeMusicSource $source): mixed => $source->likedSongs()];
        yield 'snapshot' => [static fn (FakeMusicSource $source): mixed => $source->snapshotOf(self::flowing())];
        yield 'create' => [static fn (FakeMusicSource $source): mixed => $source->create(new PlaylistName('Friday'))];
        yield 'insert' => [static fn (FakeMusicSource $source): mixed => $source->insert(self::flowing(), new Position(0), new TrackReference(Source::Fake, 't2'))];
        yield 'remove' => [static fn (FakeMusicSource $source): mixed => $source->remove(self::flowing(), new Position(1), new TrackReference(Source::Fake, 't2'), new SnapshotId('s1'))];
        yield 'move' => [static fn (FakeMusicSource $source): mixed => $source->move(self::flowing(), new Position(1), new Position(0))];
    }

    /** @param \Closure(FakeMusicSource): mixed $call */
    #[Test]
    #[\PHPUnit\Framework\Attributes\DataProvider('calls')]
    public function is_busy_for_one_call_when_asked(\Closure $call): void
    {
        $state = $this->store->load();
        $this->source->busyNext();

        try {
            $call($this->source);
            self::fail('The call should be busy.');
        } catch (SourceBusy $busy) {
            self::assertSame(1, $busy->retryAfterSeconds);
        }
        self::assertSame($state, $this->store->load());
        $this->assertLogged('fake_source.busy', []);

        $call($this->source);
    }

    #[Test]
    public function is_busy_until_a_moment_when_asked_so(): void
    {
        $until = new \DateTimeImmutable('2026-12-19T12:59:59.200000+00:00');
        $this->source->busyNext($until);

        try {
            $this->source->playlistPage(0);
            self::fail('The call should be busy.');
        } catch (SourceBusy $busy) {
            self::assertSame($until, $busy->retryAt);
            self::assertSame(3600, $busy->retryAfterSeconds, 'rounded up to a whole second');
        }
        $this->source->busyNext(new \DateTimeImmutable('2026-12-19T11:59:00+00:00'));
        try {
            $this->source->playlistPage(0);
            self::fail('The call should be busy.');
        } catch (SourceBusy $busy) {
            self::assertSame(1, $busy->retryAfterSeconds);
        }
        $this->source->busyNext();
        try {
            $this->source->playlistPage(0);
            self::fail('The call should be busy.');
        } catch (SourceBusy $busy) {
            self::assertNull($busy->retryAt);
        }
    }

    /** @param \Closure(FakeMusicSource): mixed $call */
    #[Test]
    #[\PHPUnit\Framework\Attributes\DataProvider('calls')]
    public function in_its_busy_mode_every_call_is_busy_until_the_moment_as_spotify_s_block(\Closure $call): void
    {
        $this->store->save($this->store->load()->withBusyUntil(new \DateTimeImmutable('2026-12-19T12:05:00+00:00')));
        $state = $this->store->load();
        $this->clock->modify('2026-12-19T12:00:00.250000+00:00');

        foreach ([1, 2] as $attempt) {
            try {
                $call($this->source);
                self::fail(\sprintf('Call %d should be busy.', $attempt));
            } catch (SourceBusy $busy) {
                self::assertSame(300, $busy->retryAfterSeconds, 'rounded up');
                self::assertEquals(new \DateTimeImmutable('2026-12-19T12:05:00+00:00'), $busy->retryAt);
                self::assertSame('The fake source is busy until 2026-12-19T12:05:00+00:00, as asked (flowkey:fake-source:busy).', $busy->getMessage());
            }
        }
        self::assertSame($state, $this->store->load());
        $this->assertLogged('fake_source.busy', ['until' => '2026-12-19T12:05:00+00:00']);

        $this->clock->modify('2026-12-19T12:05:00+00:00');
        $call($this->source);
    }

    /** @param \Closure(FakeMusicSource): mixed $call */
    #[Test]
    #[\PHPUnit\Framework\Attributes\DataProvider('calls')]
    public function refuses_the_djs_login_for_one_call_when_asked(\Closure $call): void
    {
        $state = $this->store->load();
        $this->source->refuseLoginNext();

        try {
            $call($this->source);
            self::fail('The call should refuse their login.');
        } catch (LoginNoLongerAccepted $refused) {
            self::assertSame('The fake source no longer accepts their login, as asked (refuseLoginNext).', $refused->getMessage());
        }
        self::assertSame($state, $this->store->load());
        $this->assertLogged('fake_source.login_refused', []);

        $call($this->source);
    }

    #[Test]
    public function snapshot_of_a_playlist_is_its_current_one(): void
    {
        self::assertEquals(new SnapshotId('s2'), $this->source->snapshotOf(new PlaylistReference(Source::Fake, 'afterglow')));
    }

    private static function flowing(): PlaylistReference
    {
        return new PlaylistReference(Source::Fake, 'flowing_2025');
    }

    /** @param array<string, mixed> $context */
    private function assertLogged(string $message, array $context): void
    {
        self::assertTrue($this->log->hasRecordThatPasses(
            static fn ($record): bool => $message === $record->message && $context === $record->context,
            Level::Info,
        ), $message);
    }
}
