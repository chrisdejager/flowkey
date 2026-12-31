<?php

declare(strict_types=1);

namespace App\Tests\Integration\Library\Command;

use App\Library\Application\Command\CreatePlaylist;
use App\Library\Application\Command\CreatePlaylistHandler;
use App\Library\Application\Port\CreatedPlaylist;
use App\Library\Application\Port\CurrentUser;
use App\Library\Application\Port\MusicSource;
use App\Library\Domain\Playlist\PlaylistName;
use App\Library\Domain\PlaylistReference;
use App\Library\Domain\SnapshotId;
use App\Library\Domain\Source;
use App\Library\Infrastructure\Dbal\DbalPlaylistLock;
use App\Library\Infrastructure\Doctrine\DoctrinePlaylistRepository;
use App\Tests\Integration\DatabaseTestCase;
use App\Tests\Support\TestUser;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Exception\DriverException;
use PHPUnit\Framework\Attributes\Test;

/** What only two connections show: from before the source makes the playlist until the index has it, nobody else adds one. */
final class CreatePlaylistHandlerTest extends DatabaseTestCase
{
    private const string ID = '0193a0f0-0000-7000-8000-00000000c001';

    #[Test]
    public function a_library_read_or_the_same_create_again_waits_until_the_index_has_the_playlist(): void
    {
        $other = DriverManager::getConnection($this->connection()->getParams());
        $other->executeStatement("SET lock_timeout = '50ms'");
        /** @return list<string>|null what the index holds once the other one gets its turn; null while it waits */
        $seenByTheOther = static function () use ($other): ?array {
            try {
                return new DbalPlaylistLock($other)->adding(TestUser::id(), static fn (): array => $other->fetchFirstColumn('SELECT id FROM playlist'));
            } catch (DriverException) {
                return null;
            }
        };
        $user = $this->createStub(CurrentUser::class);
        $user->method('id')->willReturn(TestUser::id());
        $duringTheCall = 'not called';
        $source = $this->createStub(MusicSource::class);
        $source->method('create')->willReturnCallback(static function (PlaylistName $name) use ($seenByTheOther, &$duringTheCall): CreatedPlaylist {
            $duringTheCall = $seenByTheOther();

            return new CreatedPlaylist(new PlaylistReference(Source::Fake, 'made'), new SnapshotId('s0'));
        });
        $handler = new CreatePlaylistHandler($user, new DoctrinePlaylistRepository($this->entityManager()), $source, new DbalPlaylistLock($this->connection()));

        $handler(new CreatePlaylist(self::ID, 'Friday'));

        self::assertNull($duringTheCall);
        self::assertSame([self::ID], $seenByTheOther());
        $other->close();
    }
}
