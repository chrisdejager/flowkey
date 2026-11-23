<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Library\Domain\Playlist\Playlist;
use App\Library\Domain\PlaylistId;
use App\Library\Domain\PlaylistReference;
use App\Library\Domain\SnapshotId;
use App\Library\Domain\Source;
use App\Library\Domain\UserId;
use App\Library\Infrastructure\SeededCurrentUser;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Integration tests: our infrastructure classes against the real test database (flowkey_test, rebuilt by
 * `make db-test-reset`). Every test starts with an empty index; the seeded user stays.
 */
abstract class DatabaseTestCase extends KernelTestCase
{
    protected const string OTHER_USER = '019ab0c0-0000-7000-8000-0000000000ff';

    protected function setUp(): void
    {
        self::bootKernel();
        $this->connection()->executeStatement('TRUNCATE playlist');
        $this->connection()->executeStatement('DELETE FROM app_user WHERE id <> :seeded', ['seeded' => SeededCurrentUser::ID]);
    }

    protected function connection(): Connection
    {
        return $this->entityManager()->getConnection();
    }

    protected function entityManager(): EntityManagerInterface
    {
        $entityManager = self::getContainer()->get('doctrine.orm.entity_manager');
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);

        return $entityManager;
    }

    protected static function playlist(string $id, string $externalId, string $name = 'Flowing 2025', string $user = SeededCurrentUser::ID,
        int $trackCount = 4, bool $editable = true): Playlist
    {
        return Playlist::fromSource(PlaylistId::fromString($id), UserId::fromString($user), new PlaylistReference(Source::Fake, $externalId),
            $name, new SnapshotId('s1'), $editable, true, $trackCount);
    }
}
