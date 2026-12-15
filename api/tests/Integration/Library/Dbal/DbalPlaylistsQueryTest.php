<?php

declare(strict_types=1);

namespace App\Tests\Integration\Library\Dbal;

use App\Library\Application\Query\PlaylistSummary;
use App\Shared\Domain\UserId;
use App\Library\Infrastructure\Dbal\Query\DbalPlaylistsQuery;
use App\Library\Infrastructure\Doctrine\DoctrinePlaylistRepository;
use App\Tests\Support\TestUser;
use App\Tests\Integration\DatabaseTestCase;
use PHPUnit\Framework\Attributes\Test;

final class DbalPlaylistsQueryTest extends DatabaseTestCase
{
    #[Test]
    public function the_users_playlists_by_name_ignoring_case(): void
    {
        $this->connection()->insert('app_user', ['id' => self::OTHER_USER, 'display_name' => 'Other DJ']);
        $repository = new DoctrinePlaylistRepository($this->entityManager());
        $repository->save(self::playlist('019ab0c0-1111-7000-8000-000000000001', 'stilte', 'Stilte 2026', trackCount: 3));
        $repository->save(self::playlist('019ab0c0-1111-7000-8000-000000000002', 'afterglow', 'afterglow favourites', trackCount: 0, editable: false));
        $repository->save(self::playlist('019ab0c0-1111-7000-8000-000000000003', 'chaos', 'Chaos 2026', trackCount: 4));
        $repository->save(self::playlist('019ab0c0-1111-7000-8000-000000000004', 'other', 'Another user', user: self::OTHER_USER));

        $playlists = new DbalPlaylistsQuery($this->connection())->forUser(UserId::fromString(TestUser::ID));

        self::assertEquals([
            new PlaylistSummary('019ab0c0-1111-7000-8000-000000000002', 'afterglow favourites', 0, false),
            new PlaylistSummary('019ab0c0-1111-7000-8000-000000000003', 'Chaos 2026', 4, true),
            new PlaylistSummary('019ab0c0-1111-7000-8000-000000000001', 'Stilte 2026', 3, true),
        ], $playlists);
    }
}
