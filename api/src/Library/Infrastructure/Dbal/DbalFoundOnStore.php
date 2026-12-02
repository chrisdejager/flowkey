<?php

declare(strict_types=1);

namespace App\Library\Infrastructure\Dbal;

use App\Library\Application\Sync\FoundOnStore;
use App\Library\Domain\UserId;
use Doctrine\DBAL\Connection;

final readonly class DbalFoundOnStore implements FoundOnStore
{
    /** Rows per statement: three parameters each, well below PostgreSQL's 65,535. */
    private const int CHUNK = 1000;

    public function __construct(private Connection $connection)
    {
    }

    public function recordEarliest(UserId $user, array $earliest): void
    {
        foreach (array_chunk($earliest, self::CHUNK, true) as $chunk) {
            $params = [];
            foreach ($chunk as $recording => $addedAt) {
                array_push($params, $user->toString(), $recording, $addedAt->format(\DATE_ATOM));
            }
            $rows = implode(', ', array_fill(0, \count($chunk), '(?, ?, ?)'));
            // Array keys are unique, so no row of one statement hits another's conflict.
            $this->connection->executeStatement(<<<SQL
                INSERT INTO found_on (user_id, recording_id, found_on) VALUES {$rows}
                ON CONFLICT (user_id, recording_id) DO UPDATE SET found_on = least(found_on.found_on, excluded.found_on)
                SQL, $params);
        }
    }
}
