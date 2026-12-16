<?php

declare(strict_types=1);

namespace App\Tests\Integration\Library\Dbal;

use App\Library\Application\Port\OtherEntry;
use App\Library\Application\Port\OtherEntryKind;
use App\Library\Domain\PlaylistId;
use App\Library\Domain\Position;
use App\Library\Infrastructure\Dbal\DbalOtherEntryStore;
use App\Library\Infrastructure\Doctrine\DoctrinePlaylistRepository;
use App\Tests\Integration\DatabaseTestCase;
use PHPUnit\Framework\Attributes\Test;

final class DbalOtherEntryStoreTest extends DatabaseTestCase
{
    private const string SET = '019ab0c0-1111-7000-8000-000000000001';
    private const string OTHER = '019ab0c0-1111-7000-8000-000000000002';

    #[Test]
    public function a_playlist_s_other_entries_become_exactly_the_ones_given_in_position_order(): void
    {
        $this->givenPlaylists();
        $store = new DbalOtherEntryStore($this->connection());
        $local = new OtherEntry(new Position(1), OtherEntryKind::LocalFile, 'Drum Circle', 'Someone');
        $episode = new OtherEntry(new Position(4), OtherEntryKind::Episode, 'Breathwork 12', null);
        $unavailable = new OtherEntry(new Position(0), OtherEntryKind::Unavailable, null, null);

        $store->replace(PlaylistId::fromString(self::SET), [$local, $episode]);
        $store->replace(PlaylistId::fromString(self::OTHER), [$unavailable]);
        $store->replace(PlaylistId::fromString(self::SET), [$unavailable, $episode]);

        self::assertEquals([$unavailable, $episode], $store->of(PlaylistId::fromString(self::SET)));
        self::assertEquals([$unavailable], $store->of(PlaylistId::fromString(self::OTHER)));
        $store->replace(PlaylistId::fromString(self::SET), []);
        self::assertSame([], $store->of(PlaylistId::fromString(self::SET)));
    }

    #[Test]
    public function they_go_with_their_playlist(): void
    {
        $this->givenPlaylists();
        new DbalOtherEntryStore($this->connection())->replace(PlaylistId::fromString(self::SET), [new OtherEntry(new Position(0), OtherEntryKind::Unavailable, null, null)]);

        $this->connection()->executeStatement('DELETE FROM playlist WHERE id = :id', ['id' => self::SET]);

        self::assertSame([], $this->connection()->fetchFirstColumn('SELECT position FROM playlist_other_entry'));
    }

    private function givenPlaylists(): void
    {
        $repository = new DoctrinePlaylistRepository($this->entityManager());
        $repository->save(self::playlist(self::SET, 'set'));
        $repository->save(self::playlist(self::OTHER, 'other'));
    }
}
