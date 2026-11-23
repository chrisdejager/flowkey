<?php

declare(strict_types=1);

namespace App\Tests\Integration\Library\Doctrine;

use App\Library\Domain\PlaylistReference;
use App\Library\Domain\SnapshotId;
use App\Library\Domain\Source;
use App\Library\Domain\UserId;
use App\Library\Infrastructure\Doctrine\DoctrinePlaylistRepository;
use App\Library\Infrastructure\SeededCurrentUser;
use App\Tests\Integration\DatabaseTestCase;
use Doctrine\ORM\OptimisticLockException;
use PHPUnit\Framework\Attributes\Test;

final class DoctrinePlaylistRepositoryTest extends DatabaseTestCase
{
    private const string ID = '019ab0c0-1111-7000-8000-000000000001';

    private DoctrinePlaylistRepository $repository;

    protected function setUp(): void
    {
        parent::setUp();
        $this->repository = new DoctrinePlaylistRepository($this->entityManager());
    }

    #[Test]
    public function a_saved_playlist_is_found_by_its_reference_with_everything_it_holds(): void
    {
        $this->repository->save(self::playlist(self::ID, 'flowing_2025', 'Flowing 2025', trackCount: 4, editable: false));
        $this->entityManager()->clear();

        $found = $this->repository->byReference(UserId::fromString(SeededCurrentUser::ID), new PlaylistReference(Source::Fake, 'flowing_2025'));

        self::assertNotNull($found);
        self::assertSame(self::ID, $found->id()->toString());
        self::assertSame(SeededCurrentUser::ID, $found->userId()->toString());
        self::assertEquals(new PlaylistReference(Source::Fake, 'flowing_2025'), $found->reference());
        self::assertSame('Flowing 2025', $found->name());
        self::assertSame('s1', $found->snapshot()->value);
        self::assertFalse($found->isEditable());
        self::assertTrue($found->itemsKnown());
        self::assertSame(4, $found->trackCount());
        self::assertSame(1, $found->version());
    }

    #[Test]
    public function the_reference_is_per_user_and_per_source(): void
    {
        $this->connection()->insert('app_user', ['id' => self::OTHER_USER]);
        $this->repository->save(self::playlist(self::ID, 'flowing_2025', user: self::OTHER_USER));
        $this->entityManager()->clear();

        self::assertNull($this->repository->byReference(UserId::fromString(SeededCurrentUser::ID), new PlaylistReference(Source::Fake, 'flowing_2025')));
        self::assertNull($this->repository->byReference(UserId::fromString(self::OTHER_USER), new PlaylistReference(Source::Spotify, 'flowing_2025')));
        self::assertNull($this->repository->byReference(UserId::fromString(self::OTHER_USER), new PlaylistReference(Source::Fake, 'flowing_2026')));
        self::assertNotNull($this->repository->byReference(UserId::fromString(self::OTHER_USER), new PlaylistReference(Source::Fake, 'flowing_2025')));
    }

    #[Test]
    public function saving_a_change_writes_it_and_increments_the_version(): void
    {
        $playlist = self::playlist(self::ID, 'flowing_2025');
        $this->repository->save($playlist);

        $playlist->replacedBySource('Flowing 25', new SnapshotId('s2'), true, true, 5);
        $this->repository->save($playlist);
        $this->entityManager()->clear();

        self::assertSame(
            ['name' => 'Flowing 25', 'snapshot_id' => 's2', 'track_count' => 5, 'version' => 2],
            $this->connection()->fetchAssociative('SELECT name, snapshot_id, track_count, version FROM playlist'),
        );
    }

    #[Test]
    public function concurrent_save_with_an_old_version_fails(): void
    {
        $playlist = self::playlist(self::ID, 'flowing_2025');
        $this->repository->save($playlist);
        $this->connection()->executeStatement('UPDATE playlist SET version = version + 1'); // another process saved meanwhile

        $playlist->replacedBySource('Flowing 25', new SnapshotId('s2'), true, true, 5);

        $this->expectException(OptimisticLockException::class);
        $this->repository->save($playlist);
    }

    #[Test]
    public function next_ids_are_new_time_ordered_uuids(): void
    {
        $first = $this->repository->nextId()->toString();
        $second = $this->repository->nextId()->toString();

        self::assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-7/', $first);
        self::assertNotSame($first, $second);
    }
}
