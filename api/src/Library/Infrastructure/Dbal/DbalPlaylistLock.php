<?php

declare(strict_types=1);

namespace App\Library\Infrastructure\Dbal;

use App\Library\Application\Port\PlaylistLock;
use App\Library\Domain\PlaylistId;
use Doctrine\DBAL\Connection;

/**
 * A PostgreSQL advisory lock on the playlist id, held by the connection (not a transaction) until the work is done;
 * if the process dies, the database lets go of it with the connection.
 */
final readonly class DbalPlaylistLock implements PlaylistLock
{
    public function __construct(private Connection $connection)
    {
    }

    public function holding(PlaylistId $playlist, \Closure $work): mixed
    {
        $key = ['key' => 'playlist:'.$playlist->toString()];
        $this->connection->executeQuery('SELECT pg_advisory_lock(hashtextextended(:key, 0))', $key);
        try {
            return $work();
        } finally {
            $this->connection->executeQuery('SELECT pg_advisory_unlock(hashtextextended(:key, 0))', $key);
        }
    }
}
