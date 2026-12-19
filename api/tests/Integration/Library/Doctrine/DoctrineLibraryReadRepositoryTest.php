<?php

declare(strict_types=1);

namespace App\Tests\Integration\Library\Doctrine;

use App\Library\Domain\LibraryRead\LibraryRead;
use App\Library\Domain\LibraryRead\LibraryReadId;
use App\Library\Domain\LibraryRead\ReadState;
use App\Library\Domain\LibraryRead\WaitReason;
use App\Library\Domain\LibraryRead\ReadTrigger;
use App\Library\Domain\LibraryRead\UnknownLibraryRead;
use App\Library\Application\Port\SourcePlaylist;
use App\Library\Domain\PlaylistReference;
use App\Library\Domain\SnapshotId;
use App\Library\Domain\Source;
use App\Library\Infrastructure\Dbal\DbalLibraryReadListing;
use App\Library\Infrastructure\Doctrine\DoctrineLibraryReadRepository;
use App\Tests\Integration\DatabaseTestCase;
use App\Shared\Domain\UserId;
use App\Tests\Support\TestUser;
use Doctrine\Persistence\ManagerRegistry;
use PHPUnit\Framework\Attributes\Test;

final class DoctrineLibraryReadRepositoryTest extends DatabaseTestCase
{
    private DoctrineLibraryReadRepository $repository;

    protected function setUp(): void
    {
        parent::setUp();
        $doctrine = self::getContainer()->get('doctrine');
        self::assertInstanceOf(ManagerRegistry::class, $doctrine);
        $this->repository = new DoctrineLibraryReadRepository($doctrine);
    }

    #[Test]
    public function a_new_read_is_stored_and_read_back(): void
    {
        $read = $this->queued();

        self::assertTrue($this->repository->add($read));
        $this->entityManager()->clear();
        $found = $this->repository->get($read->id());

        self::assertNotSame($read, $found);
        self::assertSame($read->id()->toString(), $found->id()->toString());
        self::assertSame(TestUser::ID, $found->userId()->toString());
        self::assertSame(ReadTrigger::Refresh, $found->trigger());
        self::assertSame(ReadState::Queued, $found->state());
        self::assertEquals(new \DateTimeImmutable('2026-12-15T10:00:00Z'), $found->queuedAt());
        self::assertEquals(new \DateTimeImmutable('2026-12-15T10:00:00Z'), $found->updatedAt());
        self::assertNull($found->playlistsTotal());
        self::assertSame(0, $found->playlistsDone());
        self::assertFalse($found->likedSongsDone());
    }

    #[Test]
    public function the_progress_is_saved(): void
    {
        $queued = $this->queued();
        $this->repository->add($queued);
        $read = $this->repository->get($queued->id());
        $read->started(new \DateTimeImmutable('2026-12-15T10:00:01Z'));
        $read->listedPage(1500, 1500, new \DateTimeImmutable('2026-12-15T10:00:05Z'));
        $this->repository->save($read);
        $this->entityManager()->clear();
        $listing = $this->repository->get($read->id());
        self::assertSame([1500, 1500, false], [$listing->listingOffset(), $listing->playlistsListed(), $listing->listingWhole()]);
        $listing->listedPage(3, null, new \DateTimeImmutable('2026-12-15T10:00:06Z'));
        $listing->playlistsRead(612, new \DateTimeImmutable('2026-12-15T10:04:00Z'));
        $listing->likedSongsRead(new \DateTimeImmutable('2026-12-15T10:04:01Z'));
        $this->repository->save($listing);
        $this->entityManager()->clear();

        $found = $this->repository->get($read->id());

        self::assertSame([1500, 1503], [$found->listingOffset(), $found->playlistsListed()]);
        self::assertSame(1503, $found->playlistsTotal());
        self::assertSame(612, $found->playlistsDone());
        self::assertTrue($found->likedSongsDone());
        self::assertEquals(new \DateTimeImmutable('2026-12-15T10:04:01Z'), $found->updatedAt());
    }

    #[Test]
    public function a_locked_read_is_read_afresh_as_another_process_left_it(): void
    {
        $queued = $this->queued();
        $this->repository->add($queued);
        $held = $this->repository->get($queued->id());
        $this->connection()->executeStatement("UPDATE sync_run SET state = 'failed', error = 'stalled', finished_at = updated_at");

        $this->connection()->beginTransaction();
        try {
            $locked = $this->repository->getLocked($queued->id());
        } finally {
            $this->connection()->rollBack();
        }

        self::assertSame(ReadState::Queued, $held->state(), 'the copy held before');
        self::assertSame(ReadState::Failed, $locked->state());
        self::assertSame($locked, $this->repository->get($queued->id()), 'the fresh copy is the one this process holds now');
    }

    #[Test]
    public function an_unknown_read_is_not_locked(): void
    {
        $this->connection()->beginTransaction();
        try {
            $this->expectException(UnknownLibraryRead::class);
            $this->repository->getLocked(LibraryReadId::fromString('019ab0c0-4444-7000-8000-0000000000ff'));
        } finally {
            $this->connection()->rollBack();
        }
    }

    #[Test]
    public function a_read_keeps_its_listing_until_it_is_saved_finished(): void
    {
        $queued = $this->queued();
        $this->repository->add($queued);
        $read = $this->repository->get($queued->id());
        $read->started(new \DateTimeImmutable('2026-12-15T10:00:01Z'));
        $listing = new DbalLibraryReadListing($this->connection());
        $listing->keep($read->id(), 0, [new SourcePlaylist(new PlaylistReference(Source::Fake, 'one'), 'One', new SnapshotId('s1'), true, true, 1)]);
        $this->repository->save($read);
        self::assertCount(1, iterator_to_array($listing->from($read->id(), 0)), 'running: kept');

        $read->failed('source_error', new \DateTimeImmutable('2026-12-15T10:00:02Z'));
        $this->repository->save($read);

        self::assertSame([], iterator_to_array($listing->from($read->id(), 0)));
    }

    #[Test]
    public function the_active_read_is_the_queued_or_running_one_of_the_user(): void
    {
        self::assertNull($this->repository->active(TestUser::id()));
        $queued = $this->queued();
        $this->repository->add($queued);
        $done = $this->repository->get($queued->id());
        $done->started(new \DateTimeImmutable('2026-12-15T10:00:01Z'));
        $done->done(new \DateTimeImmutable('2026-12-15T10:00:02Z'));
        $this->repository->save($done);
        self::assertNull($this->repository->active(TestUser::id()), 'a done read is not active');

        $queued = $this->queued();
        $this->repository->add($queued);
        $running = $this->repository->active(TestUser::id());
        self::assertNotNull($running, 'queued');
        self::assertSame($queued->id()->toString(), $running->id()->toString());
        $running->started(new \DateTimeImmutable('2026-12-15T10:00:03Z'));
        $this->repository->save($running);
        $this->entityManager()->clear();

        self::assertSame($queued->id()->toString(), $this->repository->active(TestUser::id())?->id()->toString(), 'running');
        self::assertNull($this->repository->active(UserId::fromString('019ab0c0-1111-7000-8000-0000000000ff')), 'another user');
    }

    #[Test]
    public function a_waiting_read_is_saved_with_its_moment_and_stays_active(): void
    {
        $queued = $this->queued();
        $this->repository->add($queued);
        $read = $this->repository->get($queued->id());
        $read->started(new \DateTimeImmutable('2026-12-15T10:00:01Z'));
        $read->waitUntil(new \DateTimeImmutable('2026-12-15T13:30:00Z'), WaitReason::Budget, new \DateTimeImmutable('2026-12-15T10:02:00Z'));
        $this->repository->save($read);
        $this->entityManager()->clear();

        $found = $this->repository->get($read->id());

        self::assertSame(ReadState::Waiting, $found->state());
        self::assertEquals(new \DateTimeImmutable('2026-12-15T13:30:00Z'), $found->resumesAt());
        self::assertSame(WaitReason::Budget, $found->waitReason());
        self::assertSame($read->id()->toString(), $this->repository->active(TestUser::id())?->id()->toString());
        self::assertFalse($this->repository->add($this->queued()), 'a "Refresh" while it waits queues nothing new');
    }

    #[Test]
    public function a_second_active_read_of_a_user_is_not_stored(): void
    {
        self::assertTrue($this->repository->add($this->queued()));

        self::assertFalse($this->repository->add($this->queued()));
        self::assertSame(1, $this->connection()->fetchOne('SELECT count(*) FROM sync_run'));
    }

    #[Test]
    public function changes_are_saved_and_a_done_read_counts_as_read_once(): void
    {
        $read = $this->queued();
        $this->repository->add($read);
        self::assertFalse($this->repository->hasFinishedOnce(TestUser::id()));

        $loaded = $this->repository->get($read->id());
        $loaded->started(new \DateTimeImmutable('2026-12-15T10:00:01Z'));
        $loaded->done(new \DateTimeImmutable('2026-12-15T10:02:00Z'));
        $this->repository->save($loaded);

        self::assertTrue($this->repository->hasFinishedOnce(TestUser::id()));
        self::assertSame(['state' => 'done', 'finished' => '2026-12-15 10:02:00+00'],
            $this->connection()->fetchAssociative("SELECT state, to_char(finished_at AT TIME ZONE 'UTC', 'YYYY-MM-DD HH24:MI:SS\"+00\"') AS finished FROM sync_run"));
        self::assertTrue($this->repository->add($this->queued()), 'the done read is no longer active');
    }

    #[Test]
    public function a_failed_read_is_no_read(): void
    {
        $read = $this->queued();
        $this->repository->add($read);
        $loaded = $this->repository->get($read->id());
        $loaded->failed('source_error', new \DateTimeImmutable('2026-12-15T10:02:00Z'));
        $this->repository->save($loaded);

        self::assertFalse($this->repository->hasFinishedOnce(TestUser::id()));
    }

    #[Test]
    public function the_latest_read_is_the_last_queued_of_the_user(): void
    {
        self::assertNull($this->repository->latest(TestUser::id()));
        $first = $this->queued();
        $this->repository->add($first);
        $failed = $this->repository->get($first->id());
        $failed->failed('source_error', new \DateTimeImmutable('2026-12-15T10:02:00Z'));
        $this->repository->save($failed);
        $second = LibraryRead::queued($this->repository->nextId(), TestUser::id(), ReadTrigger::Refresh, new \DateTimeImmutable('2026-12-15T11:00:00Z'));
        $this->repository->add($second);
        $this->entityManager()->clear();

        self::assertSame($second->id()->toString(), $this->repository->latest(TestUser::id())?->id()->toString());
        // queued_at keeps whole seconds: within one, the id (time-ordered, UUIDv7) tells which came last. Stored here
        // against the id order, so the row stored last is not the answer by chance.
        $this->finish($second);
        $later = $this->queuedWithin('2026-12-15T12:00:00.600Z', '019ab0c0-4444-7000-8000-0000000000c2');
        $this->finish($later);
        $this->queuedWithin('2026-12-15T12:00:00.300Z', '019ab0c0-4444-7000-8000-0000000000c1');
        $this->entityManager()->clear();
        self::assertSame($later->id()->toString(), $this->repository->latest(TestUser::id())?->id()->toString(), 'the same second');
        self::assertNull($this->repository->latest(UserId::fromString('019ab0c0-1111-7000-8000-0000000000ff')), 'another user');
    }

    #[Test]
    public function an_unknown_read_is_refused(): void
    {
        $this->expectException(UnknownLibraryRead::class);
        $this->expectExceptionMessage('No library read 019ab0c0-4444-7000-8000-0000000000ff.');

        $this->repository->get(LibraryReadId::fromString('019ab0c0-4444-7000-8000-0000000000ff'));
    }

    #[Test]
    public function a_closed_entity_manager_is_replaced_so_a_failure_can_still_be_saved(): void
    {
        $read = $this->queued();
        $this->repository->add($read);
        $this->entityManager()->close();

        $loaded = $this->repository->get($read->id());
        $loaded->failed('source_error', new \DateTimeImmutable('2026-12-15T10:02:00Z'));
        $this->repository->save($loaded);

        self::assertSame('failed', $this->connection()->fetchOne('SELECT state FROM sync_run'));
    }

    #[Test]
    public function next_ids_differ(): void
    {
        self::assertNotSame($this->repository->nextId()->toString(), $this->repository->nextId()->toString());
    }

    private function queuedWithin(string $at, string $id): LibraryRead
    {
        $read = LibraryRead::queued(LibraryReadId::fromString($id), TestUser::id(), ReadTrigger::Refresh, new \DateTimeImmutable($at));
        self::assertTrue($this->repository->add($read));

        return $read;
    }

    private function finish(LibraryRead $read): void
    {
        $finished = $this->repository->get($read->id());
        $finished->failed('login_required', $read->queuedAt());
        $this->repository->save($finished);
    }

    private function queued(): LibraryRead
    {
        return LibraryRead::queued($this->repository->nextId(), TestUser::id(), ReadTrigger::Refresh, new \DateTimeImmutable('2026-12-15T10:00:00Z'));
    }
}
