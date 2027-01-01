<?php

declare(strict_types=1);

namespace App\Tests\Integration\Library\LibraryRead;

use App\Library\Application\Command\QueueLibraryRead;
use App\Library\Application\Command\ReadLibrary;
use App\Library\Application\Command\ReadLibraryHandler;
use App\Library\Application\Lookup\AudioLookupQueue;
use App\Library\Application\Port\AudioFeatureProvider;
use App\Library\Application\Port\CreatedPlaylist;
use App\Library\Application\Port\MusicSource;
use App\Library\Application\Port\SourceItems;
use App\Library\Application\Port\SourcePlaylistPage;
use App\Library\Application\Port\SourceTrack;
use App\Library\Application\Sync\PlaylistIndexSync;
use App\Library\Application\Sync\RecordingResolver;
use App\Library\Domain\LibraryRead\LibraryReadRepository;
use App\Library\Domain\Playlist\PlaylistName;
use App\Library\Domain\PlaylistReference;
use App\Library\Domain\Position;
use App\Library\Domain\SnapshotId;
use App\Library\Domain\TrackReference;
use App\Library\Infrastructure\Dbal\DbalLibraryReadListing;
use App\Library\Infrastructure\Dbal\DbalFoundOnStore;
use App\Library\Infrastructure\Dbal\DbalOtherEntryStore;
use App\Library\Infrastructure\Dbal\DbalPlaylistLock;
use App\Library\Infrastructure\Dbal\DbalLibraryOrderStore;
use App\Library\Infrastructure\Dbal\DbalLikedSongStore;
use App\Library\Infrastructure\Dbal\DbalRecordingStore;
use App\Library\Infrastructure\Doctrine\DoctrinePlaylistRepository;
use App\Library\Infrastructure\Doctrine\DoctrineUnitOfWork;
use App\Library\Domain\AudioLookup\AudioLookup;
use App\Library\Domain\AudioLookup\AudioLookupRepository;
use App\Library\Infrastructure\Doctrine\DoctrineAudioLookupRepository;
use App\Library\Infrastructure\Fake\FakeMusicSource;
use App\Library\Infrastructure\Fake\FakePlaylist;
use App\Library\Infrastructure\Fake\FakeSourceState;
use App\Library\Infrastructure\Fake\InMemoryFakeSourceStore;
use App\Shared\Application\ActingUser;
use App\Shared\Application\CommandBus;
use App\Shared\Application\LoginNoLongerAccepted;
use App\Shared\Application\NotLoggedIn;
use App\Shared\Application\ReadBudgetUsed;
use App\Shared\Application\SourceBusy;
use App\Shared\Infrastructure\CallBudget;
use App\Shared\Infrastructure\DbalTransaction;
use App\Tests\Integration\DatabaseTestCase;
use App\Tests\Support\FakeSource;
use App\Tests\Support\InMemorySourceCalls;
use App\Tests\Support\RecordingSleeper;
use App\Tests\Support\TestUser;
use Doctrine\DBAL\Connection;
use Monolog\Handler\TestHandler;
use Monolog\Logger;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\NullLogger;
use Symfony\Component\Clock\MockClock;
use Monolog\LogRecord;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Stamp\DelayStamp;
use Symfony\Component\Messenger\Stamp\TransportMessageIdStamp;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;

/**
 * ReadLibrary step by step, on the real database and the fake source in memory: the progress each step writes, the
 * next step it queues, and how a read ends. The clock stands still, so a step of 0 seconds reads one playlist anew.
 */
final class ReadLibraryHandlerTest extends DatabaseTestCase
{
    private InMemoryFakeSourceStore $source;
    private MockClock $clock;
    private TestHandler $log;
    private string $readId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->source = new InMemoryFakeSourceStore();
        $this->source->save(new FakeSourceState(
            [
                new FakePlaylist('one', 'One', true, 's1', FakeSource::items(['a'])),
                new FakePlaylist('two', 'Two', true, 's1', FakeSource::items(['b'])),
                new FakePlaylist('three', 'Three', true, 's1', FakeSource::items(['a', 'b'])),
            ],
            [FakeSource::track('a'), FakeSource::track('b'), FakeSource::track('c')],
            FakeSource::items(['c']),
        ));
        $this->clock = new MockClock('2026-12-16T10:00:00Z');
        $this->log = new TestHandler();
        $this->service(CommandBus::class)->dispatch(new QueueLibraryRead(TestUser::ID, 'first_login'));
        $id = $this->connection()->fetchOne('SELECT id FROM sync_run');
        self::assertIsString($id);
        $this->readId = $id;
    }

    #[Test]
    public function a_step_lists_until_its_deadline_keeps_the_listing_writes_the_progress_and_queues_the_next_step(): void
    {
        self::assertSame(1, $this->step($this->handler(stepSeconds: 0)));

        self::assertSame(['state' => 'running', 'playlists_total' => 3, 'playlists_done' => 0, 'liked_songs_done' => false,
            'updated_at' => '2026-12-16 10:00:00+00'], $this->readRow());
        self::assertSame(['one', 'two', 'three'], $this->listing());
        self::assertSame(1, $this->queued());
        self::assertSame([['read' => $this->readId, 'user' => TestUser::ID, 'playlists_done' => 0, 'playlists_total' => 3,
            'liked_songs' => false]], $this->logged('library_read.step'));
        $this->assertNobodyActs();
    }

    #[Test]
    public function the_steps_go_on_until_the_djs_library_is_read_and_then_the_read_is_done_without_its_listing(): void
    {
        $handler = $this->handler(stepSeconds: 0);
        $this->step($handler);
        $this->clock->sleep(75);

        self::assertSame(4, $this->steps($handler));

        self::assertSame(['state' => 'done', 'playlists_total' => 3, 'playlists_done' => 3, 'liked_songs_done' => true,
            'updated_at' => '2026-12-16 10:01:15+00'], $this->readRow());
        self::assertSame(['One', 'Three', 'Two'], $this->connection()->fetchFirstColumn('SELECT name FROM playlist ORDER BY name'));
        self::assertSame(1, $this->connection()->fetchOne('SELECT count(*) FROM liked_song'));
        self::assertSame([], $this->listing());
        self::assertSame(0, $this->queued());
        self::assertSame([['read' => $this->readId, 'user' => TestUser::ID, 'trigger' => 'first_login', 'playlists' => 3, 'seconds' => 75]],
            $this->logged('library_read.done'));
        self::assertCount(4, $this->logged('library_read.step'));
    }

    #[Test]
    public function the_listing_goes_over_steps_a_page_each_and_a_wait_goes_on_at_the_page_it_got_to(): void
    {
        $sourceLog = new TestHandler();
        $source = new FakeMusicSource($this->source, new Logger('source', [$sourceLog]), $this->clock, playlistsPerPage: 2);
        $handler = $this->handler(stepSeconds: 0, source: $source);
        $this->step($handler);
        self::assertSame(['one', 'two'], $this->listing());
        $source->busyNext(new \DateTimeImmutable('2026-12-16T11:00:00Z'));

        $this->step($handler);

        self::assertSame(['waiting', 2, 2, null], $this->connection()->fetchNumeric('SELECT state, listing_offset, playlists_listed, playlists_total FROM sync_run'));
        self::assertSame(['one', 'two'], $this->listing(), 'kept while it waits');
        $this->clock->modify('2026-12-16T11:00:00Z');
        // The transport hands the delayed step out at 11:00 by the wall clock; here it is handled directly.
        $handler(new ReadLibrary($this->readId));
        self::assertSame(['one', 'two', 'three'], $this->listing());
        $this->steps($handler);
        self::assertSame('done', $this->readRow()['state']);
        self::assertSame([0, 2], array_map(static fn (LogRecord $record): mixed => $record->context['offset'],
            array_values(array_filter($sourceLog->getRecords(), static fn (LogRecord $record): bool => 'fake_source.playlists' === $record->message))));
        self::assertSame(3, $this->connection()->fetchOne('SELECT count(*) FROM playlist'));
    }

    #[Test]
    public function a_step_of_a_minute_reads_a_small_library_at_once(): void
    {
        self::assertSame(1, $this->steps($this->handler()));

        self::assertSame('done', $this->readRow()['state']);
        self::assertSame([], $this->logged('library_read.step'));
    }

    #[Test]
    public function a_step_of_a_read_that_is_gone_ends_quietly(): void
    {
        // The purge of a fake user's data deleted the DJ's read while its step was still queued: nothing went wrong.
        $this->connection()->executeStatement('DELETE FROM sync_run');

        self::assertSame(1, $this->step($this->handler()));

        self::assertSame(0, $this->queued());
        self::assertSame([['read' => $this->readId]], $this->logged('library_read.gone'));
        self::assertSame('INFO', $this->log->getRecords()[0]->level->getName());
        self::assertCount(1, $this->log->getRecords());
        $this->assertNobodyActs();
    }

    #[Test]
    public function a_step_taken_up_again_after_its_worker_died_goes_on_where_the_index_stopped(): void
    {
        // A deploy cut the worker off mid-read: the transport hands the step to the next worker, besides the step it
        // had queued already. Both go on from the index; the second one to come finds the read done.
        $handler = $this->handler(stepSeconds: 0);
        $this->step($handler);

        $handler(new ReadLibrary($this->readId));
        $this->steps($handler);

        self::assertSame(['state' => 'done', 'playlists_total' => 3, 'playlists_done' => 3, 'liked_songs_done' => true,
            'updated_at' => '2026-12-16 10:00:00+00'], $this->readRow());
        self::assertSame(3, $this->connection()->fetchOne('SELECT count(*) FROM playlist'));
    }

    #[Test]
    public function a_source_still_busy_after_three_waits_fails_the_read_as_busy(): void
    {
        $sleeper = new RecordingSleeper();
        $busy = $this->sourceThat(items: static fn () => throw new SourceBusy(2));

        try {
            $this->step($this->handler(source: $busy, sleeper: $sleeper));
            self::fail('The busy source should stop the read.');
        } catch (SourceBusy) {
        }

        self::assertSame([2, 2, 2], $sleeper->slept);
        self::assertSame(['failed', 'source_busy'], $this->connection()->fetchFirstColumn("SELECT state FROM sync_run UNION ALL SELECT error FROM sync_run"));
        self::assertSame([], $this->listing(), 'a failed read keeps no listing');
        self::assertSame(0, $this->queued());
        self::assertSame([['read' => $this->readId, 'user' => TestUser::ID, 'trigger' => 'first_login', 'exception' => SourceBusy::class]],
            $this->logged('library_read.failed'));
        $this->assertNobodyActs();
    }

    #[Test]
    public function a_source_asking_for_a_long_wait_pauses_the_read_and_queues_its_next_step_for_that_moment(): void
    {
        $sleeper = new RecordingSleeper();
        $busy = $this->sourceThat(items: static fn () => throw new SourceBusy(3600, retryAt: new \DateTimeImmutable('2026-12-16T11:00:00Z')));

        // No exception for Messenger: nothing went wrong in the worker, the read goes on at the moment Spotify named.
        $this->step($this->handler(source: $busy, sleeper: $sleeper));

        self::assertSame([], $sleeper->slept, 'the worker does not wait it out');
        self::assertSame(['state' => 'waiting', 'resumes_at' => '2026-12-16 11:00:00+00', 'wait_reason' => 'source_busy', 'error' => null, 'finished_at' => null], $this->waitRow());
        self::assertSame([3_600_000], $this->delaysQueued());
        self::assertSame([['read' => $this->readId, 'user' => TestUser::ID, 'resumes_at' => '2026-12-16T11:00:00+00:00', 'reason' => 'source_busy']],
            $this->logged('library_read.waiting'));
        self::assertSame('WARNING', $this->recordOf('library_read.waiting')->level->getName());
        self::assertSame([], $this->logged('library_read.failed'));
        $this->assertNobodyActs();
    }

    #[Test]
    public function a_read_at_the_reads_ceiling_waits_for_the_budget_until_the_oldest_call_leaves_the_window(): void
    {
        $calls = new InMemorySourceCalls();
        $calls->record(new \DateTimeImmutable('2026-12-15T11:00:00Z'), new \DateTimeImmutable('2026-12-15T00:00:00Z'));
        $calls->record(new \DateTimeImmutable('2026-12-15T12:00:00Z'), new \DateTimeImmutable('2026-12-15T00:00:00Z'));
        // The handler's acting context marks the calls as a library read's: the fake, as SpotifyApi, holds them back.
        $budget = new CallBudget($calls, $this->service(ActingUser::class), $this->clock, new NullLogger(), 2, 1);
        $sleeper = new RecordingSleeper();

        $this->step($this->handler(source: new FakeMusicSource($this->source, new NullLogger(), $this->clock, budget: $budget), sleeper: $sleeper));

        self::assertSame([], $sleeper->slept);
        self::assertSame(['state' => 'waiting', 'resumes_at' => '2026-12-16 11:00:00+00', 'wait_reason' => 'budget', 'error' => null, 'finished_at' => null], $this->waitRow());
        self::assertSame([3_600_000], $this->delaysQueued());
        self::assertSame([['read' => $this->readId, 'user' => TestUser::ID, 'resumes_at' => '2026-12-16T11:00:00+00:00', 'reason' => 'budget']],
            $this->logged('library_read.waiting'));
        self::assertCount(2, $calls->calls, 'no call sent');
        $this->assertNobodyActs();
        self::assertFalse($this->service(ActingUser::class)->readsLibrary(), 'the step forgets that it reads');
    }

    #[Test]
    public function a_full_budget_is_never_waited_out_in_the_step_however_soon_it_has_room(): void
    {
        // The read goes to the queue at once: in the step it would wake for every call that leaves the window.
        $sleeper = new RecordingSleeper();
        $full = $this->sourceThat(items: static fn () => throw new ReadBudgetUsed(2, new \DateTimeImmutable('2026-12-16T10:00:02Z'), 'The library reads used their calls.'));

        $this->step($this->handler(source: $full, sleeper: $sleeper));

        self::assertSame([], $sleeper->slept);
        self::assertSame(['state' => 'waiting', 'resumes_at' => '2026-12-16 10:00:02+00', 'wait_reason' => 'budget', 'error' => null, 'finished_at' => null], $this->waitRow());
        self::assertSame([2_000], $this->delaysQueued());
        self::assertSame([], $this->logged('index.source_busy'));
        self::assertSame([], $this->logged('library_read.failed'));
    }

    #[Test]
    public function a_long_wait_without_a_moment_resumes_after_the_seconds_the_source_named(): void
    {
        $this->clock->modify('2026-12-16T10:00:00.400000Z');
        $busy = $this->sourceThat(items: static fn () => throw new SourceBusy(PlaylistIndexSync::MAX_WAIT_SECONDS + 1));

        $this->step($this->handler(source: $busy));

        self::assertSame('2026-12-16 10:01:02+00', $this->waitRow()['resumes_at'], 'rounded up to a whole second');
        self::assertSame([62_000], $this->delaysQueued());
    }

    #[Test]
    public function a_wait_a_step_waits_out_itself_does_not_pause_the_read(): void
    {
        $busyOnce = new FakeMusicSource($this->source, new NullLogger(), $this->clock);
        $busyOnce->busyNext(new \DateTimeImmutable('2026-12-16T10:01:00Z'));
        $sleeper = new RecordingSleeper();

        $this->steps($this->handler(source: $busyOnce, sleeper: $sleeper));

        self::assertSame([60], $sleeper->slept);
        self::assertSame('done', $this->readRow()['state']);
        self::assertSame([], $this->logged('library_read.waiting'));
    }

    #[Test]
    public function a_step_that_comes_before_the_moment_leaves_the_waiting_read_to_its_delayed_step(): void
    {
        // The worker was killed after the pause committed and before the step was acknowledged: the transport hands
        // the step out again, while the delayed one is queued already.
        $busyOnce = new FakeMusicSource($this->source, new NullLogger(), $this->clock);
        $busyOnce->busyNext(new \DateTimeImmutable('2026-12-16T11:00:00Z'));
        $handler = $this->handler(source: $busyOnce);
        $this->step($handler);
        $this->clock->modify('2026-12-16T10:59:59Z');

        $handler(new ReadLibrary($this->readId));

        self::assertSame(['state' => 'waiting', 'resumes_at' => '2026-12-16 11:00:00+00', 'wait_reason' => 'source_busy', 'error' => null, 'finished_at' => null], $this->waitRow());
        self::assertSame([3_600_000], $this->delaysQueued(), 'one chain of steps');
        self::assertSame([['read' => $this->readId, 'user' => TestUser::ID, 'resumes_at' => '2026-12-16T11:00:00+00:00']],
            $this->logged('library_read.early_step'));
        self::assertSame('INFO', $this->recordOf('library_read.early_step')->level->getName());
        self::assertSame(0, $this->connection()->fetchOne('SELECT count(*) FROM playlist'), 'nothing read');
        $this->assertNobodyActs();
    }

    #[Test]
    public function the_step_queued_for_the_moment_runs_the_read_again_and_reads_on(): void
    {
        $busyOnce = new FakeMusicSource($this->source, new NullLogger(), $this->clock);
        $busyOnce->busyNext(new \DateTimeImmutable('2026-12-16T11:00:00Z'));
        $handler = $this->handler(source: $busyOnce);
        $this->step($handler);
        $this->clock->modify('2026-12-16T11:00:00Z');

        // The transport hands the delayed step out at 11:00 by the wall clock; here it is handled directly.
        $handler(new ReadLibrary($this->readId));

        self::assertSame(['state' => 'done', 'playlists_total' => 3, 'playlists_done' => 3, 'liked_songs_done' => true,
            'updated_at' => '2026-12-16 11:00:00+00'], $this->readRow());
        self::assertNull($this->waitRow()['resumes_at']);
        self::assertSame([['read' => $this->readId, 'user' => TestUser::ID, 'trigger' => 'first_login', 'playlists' => 3, 'seconds' => 3600]],
            $this->logged('library_read.done'));
    }

    #[Test]
    public function a_source_that_no_longer_accepts_the_djs_login_fails_the_read_as_login_required(): void
    {
        $refused = $this->sourceThat(items: static fn () => throw new LoginNoLongerAccepted('Spotify refused their access token again after its refresh: the DJ has to log in again.'));

        // No exception for Messenger: the DJ's login is no failure of the worker, the next login queues a new read.
        $this->step($this->handler(source: $refused));

        self::assertSame(['failed', 'login_required'], $this->connection()->fetchFirstColumn("SELECT state FROM sync_run UNION ALL SELECT error FROM sync_run"));
        self::assertSame([], $this->listing());
        self::assertSame(0, $this->queued());
        self::assertSame([['read' => $this->readId, 'user' => TestUser::ID, 'trigger' => 'first_login']], $this->logged('library_read.login_required'));
        self::assertSame([], $this->logged('library_read.failed'));
        $this->assertNobodyActs();
    }

    #[Test]
    public function nobody_acting_in_a_step_is_a_failure_of_the_worker_not_the_djs_login(): void
    {
        // A programming error (the step forgot to act as the read's user), so Messenger has to record it.
        $nobody = $this->sourceThat(items: static fn () => throw new NotLoggedIn());

        try {
            $this->step($this->handler(source: $nobody));
            self::fail('Nobody acting should fail the step.');
        } catch (NotLoggedIn $failure) {
            self::assertNotInstanceOf(LoginNoLongerAccepted::class, $failure);
        }

        self::assertSame(['failed', 'source_error'], $this->connection()->fetchFirstColumn("SELECT state FROM sync_run UNION ALL SELECT error FROM sync_run"));
        self::assertSame([['read' => $this->readId, 'user' => TestUser::ID, 'trigger' => 'first_login', 'exception' => NotLoggedIn::class]],
            $this->logged('library_read.failed'));
        self::assertSame([], $this->logged('library_read.login_required'));
        $this->assertNobodyActs();
    }

    #[Test]
    public function a_read_taken_over_while_its_step_ran_lets_the_step_end_quietly(): void
    {
        // The step ran longer than a read may stand still; a request marked it stalled and queued a new read.
        $takenOver = $this->sourceThat(items: function (PlaylistReference $playlist, MusicSource $fake): SourceItems {
            $this->connection()->executeStatement("UPDATE sync_run SET state = 'failed', error = 'stalled', finished_at = updated_at");

            return $fake->items($playlist);
        });

        $this->step($this->handler(source: $takenOver));

        self::assertSame(['failed', 'stalled'], $this->connection()->fetchFirstColumn("SELECT state FROM sync_run UNION ALL SELECT error FROM sync_run"));
        self::assertSame(0, $this->queued());
        self::assertSame([['read' => $this->readId, 'user' => TestUser::ID]], $this->logged('library_read.taken_over'));
        self::assertSame([], $this->logged('library_read.failed'));
        $this->assertNobodyActs();
    }

    #[Test]
    public function a_read_taken_over_after_its_last_progress_is_not_marked_done(): void
    {
        // The last thing a read does is queue the key/BPM lookup: the read is taken over right then.
        $takeOver = new readonly class($this->connection(), new DoctrineAudioLookupRepository($this->entityManager())) implements AudioLookupRepository {
            public function __construct(private Connection $connection, private AudioLookupRepository $inner)
            {
            }

            public function get(): AudioLookup
            {
                $this->connection->executeStatement("UPDATE sync_run SET state = 'failed', error = 'stalled', finished_at = updated_at");

                return $this->inner->get();
            }

            public function save(AudioLookup $lookup): void
            {
                $this->inner->save($lookup);
            }
        };

        $this->step($this->handler(sync: $this->sync(new FakeMusicSource($this->source, new NullLogger()), new RecordingSleeper(), $takeOver)));

        self::assertSame(['failed', 'stalled'], $this->connection()->fetchFirstColumn("SELECT state FROM sync_run UNION ALL SELECT error FROM sync_run"));
        self::assertSame(0, $this->queued());
        self::assertCount(1, $this->logged('library_read.taken_over'));
        self::assertSame([], $this->logged('library_read.done'));
    }

    private function handler(int $stepSeconds = 60, ?MusicSource $source = null, ?RecordingSleeper $sleeper = null, ?PlaylistIndexSync $sync = null): ReadLibraryHandler
    {
        return new ReadLibraryHandler(
            $this->service(LibraryReadRepository::class),
            $sync ?? $this->sync($source ?? new FakeMusicSource($this->source, new NullLogger()), $sleeper ?? new RecordingSleeper()),
            new DbalLibraryReadListing($this->connection()),
            $this->service(ActingUser::class),
            $this->service(CommandBus::class),
            new DbalTransaction($this->connection()),
            $this->clock,
            new Logger('worker', [$this->log]),
            $stepSeconds,
        );
    }

    private function sync(MusicSource $source, RecordingSleeper $sleeper, ?AudioLookupRepository $lookups = null): PlaylistIndexSync
    {
        $connection = $this->connection();

        return new PlaylistIndexSync(
            $source,
            new DoctrinePlaylistRepository($this->entityManager()),
            new RecordingResolver(new DbalRecordingStore($connection)),
            new DbalLikedSongStore($connection),
            new DbalFoundOnStore($connection),
            new DbalOtherEntryStore($connection),
            new DbalLibraryOrderStore($connection),
            new AudioLookupQueue($lookups ?? new DoctrineAudioLookupRepository($this->entityManager()), self::createStub(AudioFeatureProvider::class),
                $this->service(CommandBus::class), new DbalTransaction($connection), $this->clock),
            new DbalTransaction($connection),
            new DoctrineUnitOfWork($this->entityManager()),
            new NullLogger(),
            $this->clock,
            $sleeper,
            new DbalPlaylistLock($connection),
        );
    }

    /**
     * The fake source, with items or Liked songs as this test wants them.
     *
     * @param (\Closure(PlaylistReference, MusicSource): SourceItems)|null $items
     * @param (\Closure(MusicSource): array<mixed>)|null                    $likedSongs
     */
    private function sourceThat(?\Closure $items = null, ?\Closure $likedSongs = null): MusicSource
    {
        return new readonly class(new FakeMusicSource($this->source, new NullLogger()), $items, $likedSongs) implements MusicSource {
            /** @param (\Closure(PlaylistReference, MusicSource): SourceItems)|null $items */
            public function __construct(private MusicSource $inner, private ?\Closure $items, private ?\Closure $likedSongs)
            {
            }

            public function playlistPage(int $offset): SourcePlaylistPage
            {
                return $this->inner->playlistPage($offset);
            }

            public function items(PlaylistReference $playlist): SourceItems
            {
                return null === $this->items ? $this->inner->items($playlist) : ($this->items)($playlist, $this->inner);
            }

            public function likedSongs(): array
            {
                /** @var list<\App\Library\Application\Port\SourceTrack> */
                return null === $this->likedSongs ? $this->inner->likedSongs() : ($this->likedSongs)($this->inner);
            }

            public function snapshotOf(PlaylistReference $playlist): SnapshotId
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

            public function insert(PlaylistReference $playlist, Position $at, TrackReference $track): SnapshotId
            {
                throw new \LogicException('Not in this test.');
            }

            public function remove(PlaylistReference $playlist, Position $at, TrackReference $track, SnapshotId $expected): SnapshotId
            {
                throw new \LogicException('Not in this test.');
            }

            public function move(PlaylistReference $playlist, Position $from, Position $to): SnapshotId
            {
                throw new \LogicException('Not in this test.');
            }
        };
    }

    /** Handles the next step on the transport with this handler, as the worker would: how many it handled (0 or 1). */
    private function step(ReadLibraryHandler $handler): int
    {
        foreach ($this->transport()->get() as $envelope) {
            $this->transport()->ack($envelope);
            $message = $envelope->getMessage();
            self::assertInstanceOf(ReadLibrary::class, $message);
            $handler($message);

            return 1;
        }

        return 0;
    }

    /** Handles steps until none is queued: how many. */
    private function steps(ReadLibraryHandler $handler): int
    {
        $handled = 0;
        while (1 === $this->step($handler)) {
            self::assertLessThan(10, ++$handled, 'every step moves on');
        }

        return $handled;
    }

    private function queued(): int
    {
        return \count($this->transport()->getSent()) - \count($this->transport()->getAcknowledged());
    }

    private function transport(): InMemoryTransport
    {
        $transport = self::getContainer()->get('messenger.transport.library_reads');
        self::assertInstanceOf(InMemoryTransport::class, $transport);

        return $transport;
    }

    /** @return array<string, mixed> */
    private function waitRow(): array
    {
        $run = $this->connection()->fetchAssociative(<<<'SQL'
            SELECT state, to_char(resumes_at AT TIME ZONE 'UTC', 'YYYY-MM-DD HH24:MI:SS"+00"') AS resumes_at, wait_reason, error, finished_at
            FROM sync_run
            SQL);
        self::assertIsArray($run);

        return $run;
    }

    /** @return list<int|null> the delay in milliseconds of every step queued and not handled yet */
    private function delaysQueued(): array
    {
        $acknowledged = array_map(static fn (Envelope $envelope): mixed => $envelope->last(TransportMessageIdStamp::class)?->getId(),
            $this->transport()->getAcknowledged());

        return array_values(array_map(
            static fn (Envelope $envelope): ?int => $envelope->last(DelayStamp::class)?->getDelay(),
            array_filter($this->transport()->getSent(), static fn (Envelope $envelope): bool => !\in_array(
                $envelope->last(TransportMessageIdStamp::class)?->getId(), $acknowledged, true)),
        ));
    }

    private function recordOf(string $message): LogRecord
    {
        foreach ($this->log->getRecords() as $record) {
            if ($message === $record->message) {
                return $record;
            }
        }
        self::fail(\sprintf('No log line %s.', $message));
    }

    /** @return list<string> the external ids of the listing the read keeps, in order */
    private function listing(): array
    {
        /** @var list<string> */
        return $this->connection()->fetchFirstColumn('SELECT external_id FROM sync_run_playlist ORDER BY n');
    }

    /** @return array<string, mixed> */
    private function readRow(): array
    {
        $run = $this->connection()->fetchAssociative(<<<'SQL'
            SELECT state, playlists_total, playlists_done, liked_songs_done,
                to_char(updated_at AT TIME ZONE 'UTC', 'YYYY-MM-DD HH24:MI:SS"+00"') AS updated_at
            FROM sync_run
            SQL);
        self::assertIsArray($run);

        return $run;
    }

    /** @return list<array<mixed>> the context of every line with this message */
    private function logged(string $message): array
    {
        return array_values(array_map(static fn ($record): array => $record->context,
            array_filter($this->log->getRecords(), static fn ($record): bool => $message === $record->message)));
    }

    private function assertNobodyActs(): void
    {
        try {
            $this->service(ActingUser::class)->id();
            self::fail('Nobody should act after a step.');
        } catch (NotLoggedIn) {
            $this->addToAssertionCount(1);
        }
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $id
     *
     * @return T
     */
    private function service(string $id): object
    {
        $service = self::getContainer()->get($id);
        self::assertInstanceOf($id, $service);

        return $service;
    }
}
