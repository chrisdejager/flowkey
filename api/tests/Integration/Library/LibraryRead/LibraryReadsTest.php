<?php

declare(strict_types=1);

namespace App\Tests\Integration\Library\LibraryRead;

use App\Library\Application\Command\QueueLibraryRead;
use App\Library\Application\Command\QueueLibraryReadHandler;
use App\Library\Domain\LibraryRead\LibraryReadRepository;
use App\Shared\Application\Transaction;
use Monolog\Handler\TestHandler;
use Monolog\Logger;
use Psr\Clock\ClockInterface;
use App\Library\Application\Command\ReadLibrary;
use App\Library\Application\Command\ReadLibraryHandler;
use App\Library\Infrastructure\Fake\FakeItem;
use App\Library\Infrastructure\Fake\FakeMusicSource;
use App\Library\Infrastructure\Fake\FakePlaylist;
use App\Library\Infrastructure\Fake\FakeSourceState;
use App\Library\Infrastructure\Fake\FakeSourceStore;
use App\Shared\Application\ActingUser;
use App\Shared\Application\CommandBus;
use App\Shared\Application\NotLoggedIn;
use App\Tests\Integration\DatabaseTestCase;
use App\Tests\Support\FakeSource;
use App\Tests\Support\TestUser;
use App\Tests\Support\Worker;
use PHPUnit\Framework\Attributes\Test;

/** QueueLibraryRead (in the request) and ReadLibrary (on the worker), through the command bus and the transport. */
final class LibraryReadsTest extends DatabaseTestCase
{
    #[Test]
    public function a_queued_read_waits_for_the_worker_with_one_message(): void
    {
        $this->queue('first_login');

        self::assertSame([['trigger' => 'first_login', 'state' => 'queued']], $this->reads());
        self::assertSame(1, Worker::queued(self::getContainer()));
    }

    #[Test]
    public function a_read_while_one_is_queued_or_running_is_a_no_op(): void
    {
        $this->queue('first_login');
        $this->queue('refresh');
        $this->connection()->executeStatement("UPDATE sync_run SET state = 'running', started_at = date_trunc('second', now())");
        $this->queue('refresh');

        self::assertSame([['trigger' => 'first_login', 'state' => 'running']], $this->reads());
        self::assertSame(1, Worker::queued(self::getContainer()));
    }

    #[Test]
    public function a_read_that_has_not_moved_for_ten_minutes_is_taken_over_by_the_next_request(): void
    {
        $this->queue('first_login');
        $this->connection()->executeStatement("UPDATE sync_run SET state = 'running', started_at = date_trunc('second', now()), updated_at = date_trunc('second', now()) - interval '9 minutes'");
        $this->queue('refresh');
        self::assertSame([['trigger' => 'first_login', 'state' => 'running']], $this->reads(), 'still moving');

        $this->connection()->executeStatement("UPDATE sync_run SET updated_at = date_trunc('second', now()) - interval '11 minutes'");
        $this->connection()->executeStatement(<<<'SQL'
            INSERT INTO sync_run_playlist (sync_run_id, n, source, external_id, name, snapshot_id, editable, items_known, track_count)
            SELECT id, 0, 'fake', 'one', 'One', 's1', true, true, 1 FROM sync_run
            SQL);
        $this->entityManager()->clear(); // a new request
        $this->queue('refresh');

        self::assertSame([['trigger' => 'first_login', 'state' => 'failed'], ['trigger' => 'refresh', 'state' => 'queued']], $this->reads());
        self::assertSame(['stalled'], $this->connection()->fetchFirstColumn("SELECT error FROM sync_run WHERE state = 'failed'"));
        self::assertSame(0, $this->connection()->fetchOne('SELECT count(*) FROM sync_run_playlist'), 'the stalled read\'s listing goes with it');
        self::assertSame(2, Worker::queued(self::getContainer()));
    }

    #[Test]
    public function a_waiting_read_goes_on_and_is_taken_over_only_ten_minutes_after_its_moment(): void
    {
        // Spotify asked Flowkey to wait until long after the read last moved: neither "Refresh" nor a login queues
        // another read meanwhile; the waiting one goes on by itself.
        $this->queue('first_login');
        $this->connection()->executeStatement("UPDATE sync_run SET state = 'waiting', wait_reason = 'source_busy', started_at = date_trunc('second', now()) - interval '3 hours',
            updated_at = date_trunc('second', now()) - interval '3 hours', resumes_at = date_trunc('second', now()) - interval '9 minutes'");
        $this->queue('refresh');
        $this->queue('first_login');
        self::assertSame([['trigger' => 'first_login', 'state' => 'waiting']], $this->reads(), 'still waiting');

        $this->connection()->executeStatement("UPDATE sync_run SET resumes_at = date_trunc('second', now()) - interval '11 minutes'");
        $this->entityManager()->clear(); // a new request
        $this->queue('refresh');

        self::assertSame([['trigger' => 'first_login', 'state' => 'failed'], ['trigger' => 'refresh', 'state' => 'queued']], $this->reads());
        self::assertSame([null, null], $this->connection()->fetchFirstColumn('SELECT resumes_at FROM sync_run'));
    }

    #[Test]
    public function the_take_over_logs_when_the_stalled_read_last_moved(): void
    {
        $this->queue('first_login');
        $stalled = $this->connection()->fetchOne('SELECT id FROM sync_run');
        $this->connection()->executeStatement("UPDATE sync_run SET updated_at = '2026-01-01T10:00:00Z'");
        $this->entityManager()->clear();
        $log = new TestHandler();
        $handler = new QueueLibraryReadHandler($this->service(LibraryReadRepository::class), $this->service(CommandBus::class),
            $this->service(Transaction::class), $this->service(ClockInterface::class), new Logger('test', [$log]));

        $handler(new QueueLibraryRead(TestUser::ID, 'refresh'));

        $records = array_values(array_filter($log->getRecords(), static fn ($record): bool => 'library_read.taken_over' === $record->message));
        self::assertCount(1, $records);
        self::assertSame('WARNING', $records[0]->level->getName());
        self::assertSame(['read' => $stalled, 'user' => TestUser::ID, 'updated_at' => '2026-01-01T10:00:00+00:00'], $records[0]->context);
    }

    #[Test]
    public function the_message_of_a_read_taken_over_does_nothing_and_the_new_read_reads_the_library(): void
    {
        $this->givenASource();
        $this->queue('first_login');
        $this->connection()->executeStatement("UPDATE sync_run SET updated_at = date_trunc('second', now()) - interval '11 minutes'");
        $this->queue('refresh');

        Worker::run(self::getContainer());

        self::assertSame([['trigger' => 'first_login', 'state' => 'failed'], ['trigger' => 'refresh', 'state' => 'done']], $this->reads());
        self::assertSame(['The set'], $this->connection()->fetchFirstColumn('SELECT name FROM playlist'));
    }

    #[Test]
    public function the_worker_reads_the_djs_whole_library_and_marks_the_read_done(): void
    {
        $this->givenASource();
        $this->queue('first_login');

        self::assertSame(1, Worker::run(self::getContainer()));

        self::assertSame([['trigger' => 'first_login', 'state' => 'done']], $this->reads());
        self::assertSame(['The set'], $this->connection()->fetchFirstColumn('SELECT name FROM playlist'));
        self::assertSame(2, $this->connection()->fetchOne('SELECT count(*) FROM liked_song'));
        self::assertSame(1, $this->connection()->fetchOne('SELECT count(*) FROM sync_run WHERE started_at <= finished_at'));
        $this->assertNobodyActs();
    }

    #[Test]
    public function after_a_done_read_a_login_reads_nothing_and_a_refresh_reads_again(): void
    {
        $this->givenASource();
        $this->queue('first_login');
        Worker::run(self::getContainer());

        $this->queue('first_login');
        self::assertSame(0, Worker::queued(self::getContainer()));
        $this->queue('refresh');

        self::assertSame(1, Worker::queued(self::getContainer()));
        self::assertSame([['trigger' => 'first_login', 'state' => 'done'], ['trigger' => 'refresh', 'state' => 'queued']], $this->reads());
    }

    #[Test]
    public function after_a_read_stopped_for_the_djs_login_the_next_login_reads_again_what_the_dj_asked_for(): void
    {
        $this->givenASource();
        $this->queue('first_login');
        Worker::run(self::getContainer());
        $this->queue('refresh');
        $this->service(FakeMusicSource::class)->refuseLoginNext();
        self::assertSame(1, Worker::run(self::getContainer()), 'stopped without an error for Messenger');

        $this->queue('first_login');
        self::assertSame(1, Worker::queued(self::getContainer()));
        Worker::run(self::getContainer());
        $this->queue('first_login');

        self::assertSame(0, Worker::queued(self::getContainer()), 'once read again, a login reads nothing');
        self::assertSame([['trigger' => 'first_login', 'state' => 'done'], ['trigger' => 'refresh', 'state' => 'failed'], ['trigger' => 'refresh', 'state' => 'done']],
            $this->reads());
    }

    #[Test]
    public function a_read_failed_otherwise_waits_for_refresh_not_for_a_login(): void
    {
        $this->givenASource();
        $this->queue('first_login');
        Worker::run(self::getContainer());
        $this->service(FakeSourceStore::class)->save(new FakeSourceState([], [], [new FakeItem('gone', null)]));
        $this->queue('refresh');
        try {
            Worker::run(self::getContainer());
            self::fail('The read should fail on a Liked song the source does not know.');
        } catch (\RuntimeException) {
        }

        $this->queue('first_login');

        self::assertSame(0, Worker::queued(self::getContainer()));
    }

    #[Test]
    public function a_failing_read_is_marked_failed_and_the_failure_goes_on(): void
    {
        $this->service(FakeSourceStore::class)->save(new FakeSourceState([], [], [new FakeItem('gone', null)]));
        $this->queue('first_login');

        try {
            Worker::run(self::getContainer());
            self::fail('The read should fail on a Liked song the source does not know.');
        } catch (\RuntimeException $failure) {
            self::assertSame('The fake source has no track "gone".', $failure->getMessage());
        }

        self::assertSame([['state' => 'failed', 'error' => 'source_error', 'finished' => true]],
            $this->connection()->fetchAllAssociative('SELECT state, error, finished_at IS NOT NULL AS finished FROM sync_run'));
        $this->assertNobodyActs();
    }

    #[Test]
    public function a_read_that_is_finished_already_is_not_read_again(): void
    {
        $this->givenASource();
        $this->queue('first_login');
        Worker::run(self::getContainer());
        $id = $this->connection()->fetchOne('SELECT id FROM sync_run');
        self::assertIsString($id);
        $this->connection()->executeStatement('DELETE FROM liked_song');

        $this->service(ReadLibraryHandler::class)(new ReadLibrary($id));

        self::assertSame(0, $this->connection()->fetchOne('SELECT count(*) FROM liked_song'));
        self::assertSame([['trigger' => 'first_login', 'state' => 'done']], $this->reads());
    }

    private function queue(string $trigger): void
    {
        $this->service(CommandBus::class)->dispatch(new QueueLibraryRead(TestUser::ID, $trigger));
    }

    private function givenASource(): void
    {
        $this->service(FakeSourceStore::class)->save(new FakeSourceState(
            [new FakePlaylist('set', 'The set', true, 'snap-1', FakeSource::items(['t1', 't2']))],
            [FakeSource::track('t1'), FakeSource::track('t2'), FakeSource::track('t3')],
            FakeSource::items(['t3', 't1']),
        ));
    }

    /** @return list<array<string, mixed>> */
    private function reads(): array
    {
        return $this->connection()->fetchAllAssociative('SELECT trigger, state FROM sync_run ORDER BY queued_at, id');
    }

    private function assertNobodyActs(): void
    {
        $this->expectException(NotLoggedIn::class);
        $this->service(ActingUser::class)->id();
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
