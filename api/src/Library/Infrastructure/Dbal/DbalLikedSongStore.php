<?php

declare(strict_types=1);

namespace App\Library\Infrastructure\Dbal;

use App\Library\Application\Sync\LikedSongStore;
use App\Library\Domain\UserId;
use Doctrine\DBAL\Connection;

final readonly class DbalLikedSongStore implements LikedSongStore
{
    public function __construct(private Connection $connection)
    {
    }

    public function replace(UserId $user, array $likedSongs): void
    {
        $this->connection->transactional(function () use ($user, $likedSongs): void {
            $this->connection->executeStatement('DELETE FROM liked_song WHERE user_id = :user', ['user' => $user->toString()]);
            foreach ($likedSongs as $track) {
                $this->connection->executeStatement(<<<'SQL'
                    INSERT INTO liked_song (user_id, source, external_id, added_at) VALUES (:user, :source, :external_id, :added_at)
                    ON CONFLICT DO NOTHING
                    SQL, [
                    'user' => $user->toString(),
                    'source' => $track->reference->source->value,
                    'external_id' => $track->reference->externalId,
                    'added_at' => $track->addedAt?->format(\DATE_ATOM),
                ]);
            }
        });
    }
}
