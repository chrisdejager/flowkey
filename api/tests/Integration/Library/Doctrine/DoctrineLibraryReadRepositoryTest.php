<?php

declare(strict_types=1);

namespace App\Tests\Integration\Library\Doctrine;

use App\Library\Domain\LibraryRead\LibraryRead;
use App\Library\Domain\LibraryRead\LibraryReadId;
use App\Library\Domain\LibraryRead\ReadState;
use App\Library\Domain\LibraryRead\ReadTrigger;
use App\Library\Domain\LibraryRead\UnknownLibraryRead;
use App\Library\Infrastructure\Doctrine\DoctrineLibraryReadRepository;
use App\Tests\Integration\DatabaseTestCase;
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

    private function queued(): LibraryRead
    {
        return LibraryRead::queued($this->repository->nextId(), TestUser::id(), ReadTrigger::Refresh, new \DateTimeImmutable('2026-12-15T10:00:00Z'));
    }
}
