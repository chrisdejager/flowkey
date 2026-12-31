<?php

declare(strict_types=1);

namespace App\Tests\Integration\Library\Doctrine;

use App\Library\Domain\Playlist\PlaylistItem;
use App\Library\Domain\Playlist\UnknownPlaylist;
use App\Library\Domain\PlaylistId;
use App\Library\Domain\PlaylistReference;
use App\Library\Domain\Position;
use App\Library\Domain\SnapshotId;
use App\Library\Domain\Source;
use App\Library\Domain\TrackReference;
use App\Shared\Domain\UserId;
use App\Library\Infrastructure\Doctrine\DoctrinePlaylistRepository;
use App\Tests\Support\TestUser;
use App\Tests\Integration\DatabaseTestCase;
use Doctrine\ORM\OptimisticLockException;
use PHPUnit\Framework\Attributes\DataProvider;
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

        $found = $this->repository->byReference(UserId::fromString(TestUser::ID), new PlaylistReference(Source::Fake, 'flowing_2025'));

        self::assertNotNull($found);
        self::assertSame(self::ID, $found->id()->toString());
        self::assertSame(TestUser::ID, $found->userId()->toString());
        self::assertEquals(new PlaylistReference(Source::Fake, 'flowing_2025'), $found->reference());
        self::assertSame('Flowing 2025', $found->name());
        self::assertSame('s1', $found->snapshot()->value);
        self::assertFalse($found->isEditable());
        self::assertTrue($found->itemsKnown());
        self::assertSame(4, $found->trackCount());
        self::assertFalse($found->holdsOtherEntries());
        self::assertSame(1, $found->version());
    }

    #[Test]
    public function the_reference_is_per_user_and_per_source(): void
    {
        $this->connection()->insert('app_user', ['id' => self::OTHER_USER, 'display_name' => 'Other DJ']);
        $this->repository->save(self::playlist(self::ID, 'flowing_2025', user: self::OTHER_USER));
        $this->entityManager()->clear();

        self::assertNull($this->repository->byReference(UserId::fromString(TestUser::ID), new PlaylistReference(Source::Fake, 'flowing_2025')));
        self::assertNull($this->repository->byReference(UserId::fromString(self::OTHER_USER), new PlaylistReference(Source::Spotify, 'flowing_2025')));
        self::assertNull($this->repository->byReference(UserId::fromString(self::OTHER_USER), new PlaylistReference(Source::Fake, 'flowing_2026')));
        self::assertNotNull($this->repository->byReference(UserId::fromString(self::OTHER_USER), new PlaylistReference(Source::Fake, 'flowing_2025')));
    }

    #[Test]
    public function saving_a_change_writes_it_and_increments_the_version(): void
    {
        $playlist = self::playlist(self::ID, 'flowing_2025');
        $this->repository->save($playlist);

        $playlist->replacedBySource('Flowing 25', new SnapshotId('s2'), true, true, 5, [], true);
        $this->repository->save($playlist);
        $this->entityManager()->clear();

        self::assertSame(
            ['name' => 'Flowing 25', 'snapshot_id' => 's2', 'track_count' => 5, 'holds_other_entries' => true, 'version' => 2],
            $this->connection()->fetchAssociative('SELECT name, snapshot_id, track_count, holds_other_entries, version FROM playlist'),
        );
        self::assertTrue($this->repository->byReference(UserId::fromString(TestUser::ID), new PlaylistReference(Source::Fake, 'flowing_2025'))?->holdsOtherEntries());
    }

    #[Test]
    public function concurrent_save_with_an_old_version_fails(): void
    {
        $playlist = self::playlist(self::ID, 'flowing_2025');
        $this->repository->save($playlist);
        $this->connection()->executeStatement('UPDATE playlist SET version = version + 1'); // another process saved meanwhile

        $playlist->replacedBySource('Flowing 25', new SnapshotId('s2'), true, true, 5, [], false);

        $this->expectException(OptimisticLockException::class);
        $this->repository->save($playlist);
    }

    #[Test]
    public function items_are_saved_and_loaded_in_position_order(): void
    {
        $this->givenTracks('t1', 't2');
        $playlist = self::playlist(self::ID, 'flowing_2025', trackCount: 3);
        $playlist->replacedBySource('Flowing 2025', new SnapshotId('s2'), true, true, 3, [
            self::item(0, 't2', '2025-03-21T20:25:09+00:00'), self::item(1, 't1', null), self::item(2, 't2', '2025-07-05T20:16:05+00:00'),
        ], false);
        $this->repository->save($playlist);
        $this->connection()->executeStatement('UPDATE playlist_item SET added_at = added_at WHERE position = 0'); // first row last on disk
        $this->entityManager()->clear();

        $found = $this->repository->byReference(UserId::fromString(TestUser::ID), new PlaylistReference(Source::Fake, 'flowing_2025'));

        self::assertNotNull($found);
        self::assertSame(
            [[0, 't2', '2025-03-21T20:25:09+00:00'], [1, 't1', null], [2, 't2', '2025-07-05T20:16:05+00:00']],
            array_map(static fn (PlaylistItem $item): array => [$item->position()->value, $item->track()->externalId, $item->addedAt()?->format(\DATE_ATOM)], $found->items()),
        );
        self::assertSame($found, $found->items()[0]->playlist);
        self::assertIsInt($found->items()[0]->id);
    }

    #[Test]
    public function replaced_by_source_removes_items_that_are_gone(): void
    {
        $this->givenTracks('t1', 't2', 't3');
        $playlist = self::playlist(self::ID, 'flowing_2025');
        $playlist->replacedBySource('Flowing 2025', new SnapshotId('s2'), true, true, 2, [self::item(0, 't1'), self::item(1, 't2')], false);
        $this->repository->save($playlist);
        $this->entityManager()->clear();
        $loaded = $this->repository->byReference(UserId::fromString(TestUser::ID), new PlaylistReference(Source::Fake, 'flowing_2025'));
        self::assertNotNull($loaded);

        $loaded->replacedBySource('Flowing 2025', new SnapshotId('s3'), true, true, 2, [self::item(0, 't3'), self::item(1, 't1')], false);
        $this->repository->save($loaded);

        self::assertSame([[0, 't3'], [1, 't1']], $this->connection()->fetchAllNumeric('SELECT position, external_id FROM playlist_item ORDER BY position'));
    }

    #[Test]
    public function insert_in_the_middle_shifts_later_positions_in_one_flush(): void
    {
        $this->givenTracks('t1', 't2', 't3', 't9');
        $playlist = self::playlist(self::ID, 'flowing_2025');
        $playlist->replacedBySource('Flowing 2025', new SnapshotId('s2'), true, true, 3, [self::item(0, 't1'), self::item(1, 't2'), self::item(2, 't3')], false);
        $this->repository->save($playlist);
        $ids = $this->connection()->fetchFirstColumn('SELECT id FROM playlist_item ORDER BY position');
        $this->entityManager()->clear();
        $loaded = $this->repository->get(UserId::fromString(TestUser::ID), PlaylistId::fromString(self::ID));

        $loaded->inserted(new Position(1), new TrackReference(Source::Fake, 't9'), new \DateTimeImmutable('2026-11-23T10:00:00+00:00'), new SnapshotId('s3'));
        $this->repository->save($loaded);

        self::assertSame(
            [[0, 't1', $ids[0]], [1, 't9', null], [2, 't2', $ids[1]], [3, 't3', $ids[2]]],
            array_map(
                static fn (array $row): array => [$row[0], $row[1], \in_array($row[2], $ids, true) ? $row[2] : null],
                $this->connection()->fetchAllNumeric('SELECT position, external_id, id FROM playlist_item ORDER BY position'),
            ),
            'the old rows moved, one row was added',
        );
        self::assertSame(['snapshot_id' => 's3', 'track_count' => 4], $this->connection()->fetchAssociative('SELECT snapshot_id, track_count FROM playlist'));
    }

    #[Test]
    public function remove_in_the_middle_deletes_one_row_and_shifts_later_positions_in_one_flush(): void
    {
        $this->givenTracks('t1', 't2', 't3');
        $playlist = self::playlist(self::ID, 'flowing_2025');
        $playlist->replacedBySource('Flowing 2025', new SnapshotId('s2'), true, true, 3, [self::item(0, 't1'), self::item(1, 't2'), self::item(2, 't3')], false);
        $this->repository->save($playlist);
        $ids = $this->connection()->fetchFirstColumn('SELECT id FROM playlist_item ORDER BY position');
        $this->entityManager()->clear();
        $loaded = $this->repository->get(UserId::fromString(TestUser::ID), PlaylistId::fromString(self::ID));

        $loaded->removed(new Position(1), new SnapshotId('s3'));
        $this->repository->save($loaded);

        self::assertSame(
            [[0, 't1', $ids[0]], [1, 't3', $ids[2]]],
            $this->connection()->fetchAllNumeric('SELECT position, external_id, id FROM playlist_item ORDER BY position'),
            'the old rows moved, one row went',
        );
        self::assertSame(['snapshot_id' => 's3', 'track_count' => 2], $this->connection()->fetchAssociative('SELECT snapshot_id, track_count FROM playlist'));
    }

    /** @return iterable<string, array{int, int, list<int>}> the last one: the rows by where they were */
    public static function movesOverTheWholePlaylist(): iterable
    {
        yield 'the last one to the top' => [3, 0, [3, 0, 1, 2]];
        yield 'the first one to the end' => [0, 3, [1, 2, 3, 0]];
    }

    /** @param list<int> $order */
    #[Test]
    #[DataProvider('movesOverTheWholePlaylist')]
    public function a_move_over_the_whole_playlist_shifts_every_row_in_one_flush(int $from, int $to, array $order): void
    {
        $this->givenTracks('t1', 't2', 't3', 't4');
        $playlist = self::playlist(self::ID, 'flowing_2025');
        $playlist->replacedBySource('Flowing 2025', new SnapshotId('s2'), true, true, 4,
            [self::item(0, 't1'), self::item(1, 't2'), self::item(2, 't3'), self::item(3, 't4')], false);
        $this->repository->save($playlist);
        $rows = $this->connection()->fetchAllNumeric('SELECT external_id, id, added_at FROM playlist_item ORDER BY position');
        $version = $this->connection()->fetchOne('SELECT version FROM playlist');
        self::assertIsInt($version);
        $this->entityManager()->clear();
        $loaded = $this->repository->get(UserId::fromString(TestUser::ID), PlaylistId::fromString(self::ID));

        $loaded->moved(new Position($from), new Position($to), new SnapshotId('s3'));
        $this->repository->save($loaded);

        self::assertSame(array_map(static fn (int $was): array => $rows[$was], $order),
            $this->connection()->fetchAllNumeric('SELECT external_id, id, added_at FROM playlist_item ORDER BY position'), 'the same rows');
        self::assertSame([0, 1, 2, 3], $this->connection()->fetchFirstColumn('SELECT position FROM playlist_item ORDER BY position'));
        self::assertSame(['snapshot_id' => 's3', 'track_count' => 4, 'version' => $version + 1],
            $this->connection()->fetchAssociative('SELECT snapshot_id, track_count, version FROM playlist'));
    }

    #[Test]
    public function get_finds_the_djs_playlist_by_id_and_nobody_elses(): void
    {
        $this->connection()->insert('app_user', ['id' => self::OTHER_USER, 'display_name' => 'Other DJ']);
        $this->repository->save(self::playlist(self::ID, 'flowing_2025', user: self::OTHER_USER));
        $this->entityManager()->clear();

        self::assertSame('flowing_2025', $this->repository->get(UserId::fromString(self::OTHER_USER), PlaylistId::fromString(self::ID))->reference()->externalId);

        self::assertSame('flowing_2025', $this->repository->find(UserId::fromString(self::OTHER_USER), PlaylistId::fromString(self::ID))?->reference()->externalId);
        self::assertNull($this->repository->find(UserId::fromString(TestUser::ID), PlaylistId::fromString(self::ID)));

        $this->expectException(UnknownPlaylist::class);
        $this->repository->get(UserId::fromString(TestUser::ID), PlaylistId::fromString(self::ID));
    }

    #[Test]
    public function next_ids_are_new_time_ordered_uuids(): void
    {
        $first = $this->repository->nextId()->toString();
        $second = $this->repository->nextId()->toString();

        self::assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-7/', $first);
        self::assertNotSame($first, $second);
    }

    private function givenTracks(string ...$ids): void
    {
        foreach ($ids as $n => $id) {
            $recording = \sprintf('019ab0c0-3333-7000-8000-%012d', $n);
            $this->connection()->executeStatement("INSERT INTO recording (id, title, artists, duration_ms) VALUES (:id, :id, '{}', 1)", ['id' => $recording]);
            $this->connection()->insert('source_reference', ['source' => 'fake', 'external_id' => $id, 'recording_id' => $recording]);
        }
    }

    private static function item(int $position, string $track, ?string $addedAt = null): PlaylistItem
    {
        return new PlaylistItem(new Position($position), new TrackReference(Source::Fake, $track), null === $addedAt ? null : new \DateTimeImmutable($addedAt));
    }
}
