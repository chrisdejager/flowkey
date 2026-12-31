<?php

declare(strict_types=1);

namespace App\Tests\Integration\Library\Dbal;

use App\Library\Domain\PlaylistReference;
use App\Library\Domain\Source;
use App\Library\Infrastructure\Dbal\DbalLibraryOrderStore;
use App\Library\Infrastructure\Doctrine\DoctrinePlaylistRepository;
use App\Shared\Domain\UserId;
use App\Tests\Integration\DatabaseTestCase;
use App\Tests\Support\TestUser;
use PHPUnit\Framework\Attributes\Test;

final class DbalLibraryOrderStoreTest extends DatabaseTestCase
{
    #[Test]
    public function the_djs_playlist_takes_its_place_and_another_user_s_playlist_with_the_same_reference_keeps_its_own(): void
    {
        $this->connection()->insert('app_user', ['id' => self::OTHER_USER, 'display_name' => 'Other DJ']);
        $repository = new DoctrinePlaylistRepository($this->entityManager());
        $repository->save(self::playlist('019ab0c0-1111-7000-8000-000000000001', 'set', 'Set'));
        $repository->save(self::playlist('019ab0c0-1111-7000-8000-000000000002', 'other', 'Other'));
        $repository->save(self::playlist('019ab0c0-1111-7000-8000-000000000003', 'set', 'Set', user: self::OTHER_USER));
        $store = new DbalLibraryOrderStore($this->connection());

        $store->place(UserId::fromString(TestUser::ID), new PlaylistReference(Source::Fake, 'set'), 4);
        $store->place(UserId::fromString(TestUser::ID), new PlaylistReference(Source::Fake, 'set'), 2);

        self::assertSame(
            [['019ab0c0-1111-7000-8000-000000000001', 2], ['019ab0c0-1111-7000-8000-000000000002', null], ['019ab0c0-1111-7000-8000-000000000003', null]],
            $this->connection()->fetchAllNumeric('SELECT id, source_position FROM playlist ORDER BY id'),
        );
    }
}
