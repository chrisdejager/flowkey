<?php

declare(strict_types=1);

namespace App\Tests\Integration\Library\Sync;

use App\Library\Application\Port\CreatedPlaylist;
use App\Library\Application\Port\MusicSource;
use App\Library\Application\Port\SourceItems;
use App\Library\Application\Port\SourcePlaylistPage;
use App\Library\Application\Port\SourceTrack;
use App\Library\Application\Lookup\AudioLookupQueue;
use App\Library\Application\Sync\PlaylistIndexSync;
use App\Library\Application\Sync\RecordingResolver;
use App\Library\Domain\Playlist\PlaylistName;
use App\Library\Domain\PlaylistReference as Reference;
use App\Library\Domain\Position;
use App\Library\Domain\SnapshotId;
use App\Library\Domain\Source;
use App\Library\Domain\TrackReference;
use App\Library\Infrastructure\Dbal\DbalFoundOnStore;
use App\Library\Infrastructure\Dbal\DbalOtherEntryStore;
use App\Library\Infrastructure\Dbal\DbalPlaylistLock;
use App\Library\Infrastructure\Dbal\DbalLibraryOrderStore;
use App\Library\Infrastructure\Dbal\DbalLikedSongStore;
use App\Library\Infrastructure\Dbal\DbalRecordingStore;
use App\Library\Infrastructure\Doctrine\DoctrinePlaylistRepository;
use App\Library\Infrastructure\Doctrine\DoctrineUnitOfWork;
use App\Library\Infrastructure\Fake\FakeMusicSource;
use App\Library\Infrastructure\Fake\FakePlaylist;
use App\Library\Infrastructure\Fake\FakeSourceState;
use App\Library\Infrastructure\Fake\InMemoryFakeSourceStore;
use App\Shared\Application\SourceBusy;
use App\Shared\Domain\UserId;
use App\Shared\Infrastructure\DbalTransaction;
use App\Tests\Integration\DatabaseTestCase;
use App\Tests\Support\FakeSource;
use App\Tests\Support\RecordingProgress;
use App\Tests\Support\RecordingSleeper;
use App\Tests\Support\TestUser;
use Monolog\Handler\TestHandler;
use Monolog\Logger;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\NullLogger;
use Symfony\Component\Clock\MockClock;

/** A library read in steps (readStep): the deadline, the progress it reports, and waiting out a busy source. */
final class PlaylistIndexSyncStepsTest extends DatabaseTestCase
{
    private InMemoryFakeSourceStore $source;
    private MockClock $clock;
    private TestHandler $syncLog;
    private RecordingSleeper $sleeper;
    private RecordingProgress $recorded;
    private UserId $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->source = new InMemoryFakeSourceStore();
        $this->clock = new MockClock('2026-12-16T10:00:00Z');
        $this->syncLog = new TestHandler();
        $this->sleeper = new RecordingSleeper();
        $this->user = UserId::fromString(TestUser::ID);
    }

    #[Test]
    public function before_the_deadline_one_step_reads_everything(): void
    {
        $this->givenThreePlaylists();

        self::assertTrue($this->sync()->readStep($this->user, $this->progress(), $this->clock->now()->modify('+60 seconds')));

        self::assertSame(['listed 3 from 0', 'read 1', 'read 2', 'read 3', 'liked songs'], $this->recorded->calls);
        self::assertSame(3, $this->connection()->fetchOne('SELECT count(*) FROM playlist'));
        self::assertSame(1, $this->connection()->fetchOne('SELECT count(*) FROM liked_song'));
        $listed = array_values(array_filter($this->syncLog->getRecords(), static fn ($record): bool => 'index.playlists_listed' === $record->message));
        self::assertSame([['offset' => 0, 'count' => 3, 'total' => 3]], array_map(static fn ($record): array => array_diff_key($record->context, ['ms' => 0]), $listed));
    }

    #[Test]
    public function past_the_deadline_a_step_finishes_the_page_or_playlist_it_began_and_the_next_steps_go_on_from_there(): void
    {
        $this->givenThreePlaylists();
        $deadline = $this->clock->now()->modify('-1 second');
        $sync = $this->sync();
        $progress = $this->progress();

        self::assertFalse($sync->readStep($this->user, $progress, $deadline));
        self::assertSame(['listed 3 from 0'], $this->recorded->calls, 'a page listed is a step that moved');
        self::assertSame(0, $this->connection()->fetchOne('SELECT count(*) FROM playlist'));

        self::assertFalse($sync->readStep($this->user, $progress, $deadline));
        self::assertSame(['listed 3 from 0', 'read 1'], $this->recorded->calls, 'the listing is not asked for again');
        self::assertSame(['One'], $this->connection()->fetchFirstColumn('SELECT name FROM playlist'));

        self::assertFalse($sync->readStep($this->user, $progress, $deadline));
        self::assertFalse($sync->readStep($this->user, $progress, $deadline));
        self::assertSame(['listed 3 from 0', 'read 1', 'read 2', 'read 3'], $this->recorded->calls, 'it stops before their Liked songs too');
        self::assertSame(0, $this->connection()->fetchOne('SELECT count(*) FROM liked_song'));

        self::assertTrue($sync->readStep($this->user, $progress, $deadline));
        self::assertSame(['listed 3 from 0', 'read 1', 'read 2', 'read 3', 'liked songs'], $this->recorded->calls, 'nothing read anew yet, so on to the end');
        self::assertSame(['One', 'Three', 'Two'], $this->connection()->fetchFirstColumn('SELECT name FROM playlist ORDER BY name'));
        self::assertSame(1, $this->connection()->fetchOne('SELECT count(*) FROM liked_song'));
    }

    #[Test]
    public function the_listing_goes_over_steps_a_page_each_past_the_deadline(): void
    {
        $this->givenThreePlaylists();
        $deadline = $this->clock->now()->modify('-1 second');
        $sync = $this->sync(new FakeMusicSource($this->source, new NullLogger(), $this->clock, playlistsPerPage: 2));
        $progress = $this->progress();

        self::assertFalse($sync->readStep($this->user, $progress, $deadline));
        self::assertFalse($sync->readStep($this->user, $progress, $deadline));
        self::assertSame(['listed 2 from 0', 'listed 1 from 2'], $this->recorded->calls);
        self::assertSame(3, $progress->playlistsTotal());

        self::assertFalse($sync->readStep($this->user, $progress, $deadline));
        self::assertSame(['listed 2 from 0', 'listed 1 from 2', 'read 1'], $this->recorded->calls);
    }

    #[Test]
    public function a_step_walks_past_the_playlists_that_are_current_without_stopping(): void
    {
        $this->givenThreePlaylists();
        $this->sync()->syncAll($this->user);
        $this->source->save($this->source->load()->withPlaylist(new FakePlaylist('two', 'Two', true, 's2', FakeSource::items(['a']))));
        $deadline = $this->clock->now()->modify('-1 second');
        $sync = $this->sync();
        $progress = $this->progress();
        $sync->readStep($this->user, $progress, $deadline);

        self::assertFalse($sync->readStep($this->user, $progress, $deadline));

        self::assertSame(['listed 3 from 0', 'read 1', 'read 2'], $this->recorded->calls, 'One is current, Two changed');
    }

    #[Test]
    public function a_read_reads_the_playlists_it_listed_and_what_changed_meanwhile_is_seen_by_the_next_read(): void
    {
        $this->givenThreePlaylists();
        $deadline = $this->clock->now()->modify('-1 second');
        $sync = $this->sync();
        $progress = $this->progress();
        $sync->readStep($this->user, $progress, $deadline);
        $state = $this->source->load();
        $this->source->save(new FakeSourceState([...$state->playlists, new FakePlaylist('four', 'Four', true, 's1', FakeSource::items(['c']))],
            $state->tracks, $state->likedSongs));

        while (!$sync->readStep($this->user, $progress, $deadline)) {
            continue;
        }

        self::assertSame(['One', 'Three', 'Two'], $this->connection()->fetchFirstColumn('SELECT name FROM playlist ORDER BY name'));
        $sync->syncAll($this->user);
        self::assertSame(['Four', 'One', 'Three', 'Two'], $this->connection()->fetchFirstColumn('SELECT name FROM playlist ORDER BY name'));
    }

    #[Test]
    public function a_step_that_reaches_the_deadline_exactly_stops_too(): void
    {
        $this->givenThreePlaylists();

        self::assertFalse($this->sync()->readStep($this->user, $this->progress(), $this->clock->now()));

        self::assertSame(['listed 3 from 0'], $this->recorded->calls);
    }

    #[Test]
    public function steps_end_with_the_same_index_as_one_whole_read(): void
    {
        $this->givenThreePlaylists();
        $sync = $this->sync();
        $progress = $this->progress();
        $steps = 1;
        while (!$sync->readStep($this->user, $progress, $this->clock->now()->modify('-1 second'))) {
            ++$steps;
        }
        self::assertSame(5, $steps, 'the listing, three playlists, then their Liked songs');
        $stepped = $this->everything();
        foreach (['playlist_item', 'liked_song', 'found_on', 'audio_features', 'source_reference', 'recording', 'playlist'] as $table) {
            $this->connection()->executeStatement("DELETE FROM {$table}");
        }

        $sync->syncAll($this->user);

        self::assertEquals(self::withoutIds($stepped), self::withoutIds($this->everything()));
    }

    #[Test]
    public function a_busy_source_is_waited_out_and_asked_again(): void
    {
        $this->givenThreePlaylists();
        $source = $this->busySource(['playlistPage' => [2], 'items' => [3, 1], 'likedSongs' => [5]]);

        self::assertTrue($this->sync($source)->readStep($this->user, $this->progress(), $this->clock->now()->modify('+60 seconds')));

        self::assertSame([2, 3, 1, 5], $this->sleeper->slept);
        self::assertSame(3, $this->connection()->fetchOne('SELECT count(*) FROM playlist'));
        self::assertSame(1, $this->connection()->fetchOne('SELECT count(*) FROM liked_song'));
        $waits = array_values(array_filter($this->syncLog->getRecords(), static fn ($record): bool => 'index.source_busy' === $record->message));
        self::assertSame([[2, 1], [3, 1], [1, 2], [5, 1]], array_map(static fn ($record): array => [$record->context['retry_after'], $record->context['wait']], $waits));
    }

    #[Test]
    public function a_source_busy_after_three_waits_stops_the_read(): void
    {
        $this->givenThreePlaylists();
        $source = $this->busySource(['items' => [1, 2, 3, 4]]);

        try {
            $this->sync($source)->readStep($this->user, $this->progress(), $this->clock->now()->modify('+60 seconds'));
            self::fail('A source busy a fourth time should stop the read.');
        } catch (SourceBusy $busy) {
            self::assertSame(4, $busy->retryAfterSeconds);
        }

        self::assertSame([1, 2, 3], $this->sleeper->slept);
        self::assertSame(0, $this->connection()->fetchOne('SELECT count(*) FROM playlist'));
    }

    #[Test]
    public function a_wait_longer_than_a_minute_is_not_waited_out(): void
    {
        $this->givenThreePlaylists();
        $source = $this->busySource(['playlistPage' => [60, 61]]);

        try {
            $this->sync($source)->readStep($this->user, $this->progress(), $this->clock->now()->modify('+60 seconds'));
            self::fail('A source busy for more than a minute should stop the read.');
        } catch (SourceBusy $busy) {
            self::assertSame(61, $busy->retryAfterSeconds);
        }

        self::assertSame([60], $this->sleeper->slept);
    }

    #[Test]
    public function the_reload_of_one_playlist_does_not_wait_for_a_busy_source(): void
    {
        // syncOne runs in the DJ's request: a busy source answers 503 at once, the worker's read is the one that waits.
        $this->givenThreePlaylists();
        $this->sync()->syncAll($this->user);
        $one = new DoctrinePlaylistRepository($this->entityManager())->byReference($this->user, new Reference(Source::Fake, 'one'));
        self::assertNotNull($one);
        $source = $this->busySource(['items' => [1]]);

        $this->expectException(SourceBusy::class);
        try {
            $this->sync($source)->syncOne($one);
        } finally {
            self::assertSame([], $this->sleeper->slept);
        }
    }

    private function givenThreePlaylists(): void
    {
        $this->source->save(new FakeSourceState(
            [
                new FakePlaylist('one', 'One', true, 's1', FakeSource::items(['a'])),
                new FakePlaylist('two', 'Two', true, 's1', FakeSource::items(['b'])),
                new FakePlaylist('three', 'Three', true, 's1', FakeSource::items(['a', 'b'])),
            ],
            [FakeSource::track('a'), FakeSource::track('b'), FakeSource::track('c')],
            FakeSource::items(['c']),
        ));
    }

    private function progress(): RecordingProgress
    {
        $this->recorded = new RecordingProgress();

        return $this->recorded;
    }

    /**
     * The fake source, busy for the first calls of a method: one SourceBusy per Retry-After listed, then it answers.
     *
     * @param array<'playlistPage'|'items'|'likedSongs', list<int>> $busy
     */
    private function busySource(array $busy): MusicSource
    {
        return new class(new FakeMusicSource($this->source, new NullLogger()), $busy) implements MusicSource {
            /** @param array<string, list<int>> $busy */
            public function __construct(private readonly MusicSource $inner, private array $busy)
            {
            }

            public function playlistPage(int $offset): SourcePlaylistPage
            {
                $this->busy('playlistPage');

                return $this->inner->playlistPage($offset);
            }

            public function items(Reference $playlist): SourceItems
            {
                $this->busy('items');

                return $this->inner->items($playlist);
            }

            public function likedSongs(): array
            {
                $this->busy('likedSongs');

                return $this->inner->likedSongs();
            }

            public function snapshotOf(Reference $playlist): SnapshotId
            {
                return $this->inner->snapshotOf($playlist);
            }

            public function like(TrackReference $track, \DateTimeImmutable $at): SourceTrack
            {
                throw new \LogicException('Not in this test.');
            }

            public function create(PlaylistName $name): CreatedPlaylist
            {
                throw new \LogicException('Not in this test.');
            }

            public function insert(Reference $playlist, Position $at, TrackReference $track): SnapshotId
            {
                throw new \LogicException('Not in this test.');
            }

            public function remove(Reference $playlist, Position $at, TrackReference $track, SnapshotId $expected): SnapshotId
            {
                throw new \LogicException('Not in this test.');
            }

            public function move(Reference $playlist, Position $from, Position $to): SnapshotId
            {
                throw new \LogicException('Not in this test.');
            }

            private function busy(string $method): void
            {
                $this->busy[$method] ??= [];
                $retryAfter = array_shift($this->busy[$method]);
                if (null !== $retryAfter) {
                    throw new SourceBusy($retryAfter);
                }
            }
        };
    }

    private function sync(?MusicSource $source = null): PlaylistIndexSync
    {
        $connection = $this->connection();

        return new PlaylistIndexSync(
            $source ?? new FakeMusicSource($this->source, new NullLogger()),
            new DoctrinePlaylistRepository($this->entityManager()),
            new RecordingResolver(new DbalRecordingStore($connection)),
            new DbalLikedSongStore($connection),
            new DbalFoundOnStore($connection),
            new DbalOtherEntryStore($connection),
            new DbalLibraryOrderStore($connection),
            $this->lookupQueue(),
            new DbalTransaction($connection),
            new DoctrineUnitOfWork($this->entityManager()),
            new Logger('sync', [$this->syncLog]),
            $this->clock,
            $this->sleeper,
            new DbalPlaylistLock($connection),
        );
    }

    private function lookupQueue(): AudioLookupQueue
    {
        $queue = self::getContainer()->get(AudioLookupQueue::class);
        self::assertInstanceOf(AudioLookupQueue::class, $queue);

        return $queue;
    }

    /** @return array<string, list<array<string, mixed>>> every row the sync writes */
    private function everything(): array
    {
        $rows = [];
        foreach (['playlist', 'playlist_item', 'recording', 'source_reference', 'liked_song', 'found_on', 'audio_features'] as $table) {
            $rows[$table] = $this->connection()->fetchAllAssociative("SELECT * FROM {$table}");
        }

        return $rows;
    }

    /**
     * The rows without their generated ids, sorted, so two reads into an empty index compare.
     *
     * @param array<string, list<array<string, mixed>>> $rows
     *
     * @return array<string, list<string>>
     */
    private static function withoutIds(array $rows): array
    {
        $plain = [];
        foreach ($rows as $table => $tableRows) {
            $plain[$table] = array_map(static fn (array $row): string => json_encode(array_diff_key($row,
                array_flip(['id', 'playlist_id', 'recording_id', 'version', 'fetched_at'])), \JSON_THROW_ON_ERROR), $tableRows);
            sort($plain[$table]);
        }

        return $plain;
    }
}
