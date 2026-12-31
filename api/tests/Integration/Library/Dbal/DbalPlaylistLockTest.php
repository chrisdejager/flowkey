<?php

declare(strict_types=1);

namespace App\Tests\Integration\Library\Dbal;

use App\Library\Domain\PlaylistId;
use App\Library\Infrastructure\Dbal\DbalPlaylistLock;
use App\Shared\Domain\UserId;
use App\Tests\Integration\DatabaseTestCase;
use App\Tests\Support\TestUser;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Exception\DriverException;
use PHPUnit\Framework\Attributes\Test;

final class DbalPlaylistLockTest extends DatabaseTestCase
{
    private const string PLAYLIST = '0193a0f0-0000-7000-8000-00000000a001';
    private const string OTHER_PLAYLIST = '0193a0f0-0000-7000-8000-00000000a002';

    private Connection $other;

    protected function setUp(): void
    {
        parent::setUp();
        $this->other = DriverManager::getConnection($this->connection()->getParams());
        $this->other->executeStatement("SET lock_timeout = '50ms'");
    }

    protected function tearDown(): void
    {
        $this->other->close();
        parent::tearDown();
    }

    #[Test]
    public function a_second_connection_waits_for_the_playlist_while_the_work_runs_and_gets_it_after(): void
    {
        $lock = new DbalPlaylistLock($this->connection());

        $answer = $lock->holding(PlaylistId::fromString(self::PLAYLIST), function (): string {
            self::assertFalse($this->takenByTheOther(self::PLAYLIST));
            self::assertTrue($this->takenByTheOther(self::OTHER_PLAYLIST), 'another playlist is not held');

            return 'done';
        });

        self::assertSame('done', $answer);
        self::assertTrue($this->takenByTheOther(self::PLAYLIST));
    }

    #[Test]
    public function the_playlist_is_let_go_when_the_work_fails(): void
    {
        $lock = new DbalPlaylistLock($this->connection());

        $failure = null;
        try {
            $lock->holding(PlaylistId::fromString(self::PLAYLIST), static function (): void {
                throw new \RuntimeException('failed');
            });
        } catch (\RuntimeException $e) {
            $failure = $e->getMessage();
        }

        self::assertSame('failed', $failure, 'The failure comes through.');
        self::assertTrue($this->takenByTheOther(self::PLAYLIST));
    }

    #[Test]
    public function one_at_a_time_adds_a_playlist_to_a_user_s_index(): void
    {
        $lock = new DbalPlaylistLock($this->connection());

        $answer = $lock->adding(TestUser::id(), function (): string {
            self::assertFalse($this->takenByTheOtherFor(TestUser::id()));
            self::assertTrue($this->takenByTheOtherFor(UserId::fromString(self::OTHER_USER)), 'another user is not held');
            self::assertTrue($this->takenByTheOther(self::PLAYLIST), 'nor are the playlists there are');

            return 'done';
        });

        self::assertSame('done', $answer);
        self::assertTrue($this->takenByTheOtherFor(TestUser::id()));
    }

    /** Whether the other connection gets the playlist within its lock timeout; it lets go of it right away. */
    private function takenByTheOther(string $playlist): bool
    {
        return self::taken(fn (): bool => new DbalPlaylistLock($this->other)->holding(PlaylistId::fromString($playlist), static fn (): bool => true));
    }

    /** The same for adding a playlist to a user's index. */
    private function takenByTheOtherFor(UserId $user): bool
    {
        return self::taken(fn (): bool => new DbalPlaylistLock($this->other)->adding($user, static fn (): bool => true));
    }

    /** @param \Closure(): bool $take */
    private static function taken(\Closure $take): bool
    {
        try {
            return $take();
        } catch (DriverException $e) {
            self::assertStringContainsString('Lock not available', $e->getMessage());

            return false;
        }
    }
}
