<?php

declare(strict_types=1);

namespace App\Library\Infrastructure\Dbal;

use App\Library\Application\Sync\LikedSongStore;
use App\Library\Domain\UserId;
use Doctrine\DBAL\Connection;

final readonly class DbalLikedSongStore implements LikedSongStore
{
    /** Rows per statement: four parameters each, well below PostgreSQL's 65,535. */
    private const int CHUNK = 1000;

    public function __construct(private Connection $connection)
    {
    }

    public function replace(UserId $user, array $likedSongs): void
    {
        $this->connection->transactional(function () use ($user, $likedSongs): void {
            $this->connection->executeStatement('DELETE FROM liked_song WHERE user_id = :user', ['user' => $user->toString()]);
            foreach (array_chunk($likedSongs, self::CHUNK) as $chunk) {
                $params = [];
                foreach ($chunk as $track) {
                    array_push($params, $user->toString(), $track->reference->source->value, $track->reference->externalId, $track->addedAt?->format(\DATE_ATOM));
                }
                $rows = implode(', ', array_fill(0, \count($chunk), '(?, ?, ?, ?)'));
                // A track twice in one statement is no problem for DO NOTHING, as long as no row needs an update.
                $this->connection->executeStatement(<<<SQL
                    INSERT INTO liked_song (user_id, source, external_id, added_at) VALUES {$rows}
                    ON CONFLICT DO NOTHING
                    SQL, $params);
            }
        });
    }
}
