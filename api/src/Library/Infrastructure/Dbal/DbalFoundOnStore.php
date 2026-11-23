<?php

declare(strict_types=1);

namespace App\Library\Infrastructure\Dbal;

use App\Library\Application\Sync\FoundOnStore;
use App\Library\Domain\UserId;
use Doctrine\DBAL\Connection;

final readonly class DbalFoundOnStore implements FoundOnStore
{
    public function __construct(private Connection $connection)
    {
    }

    public function recordEarliest(UserId $user, array $earliest): void
    {
        foreach ($earliest as $recording => $addedAt) {
            $this->connection->executeStatement(<<<'SQL'
                INSERT INTO found_on (user_id, recording_id, found_on) VALUES (:user, :recording, :found_on)
                ON CONFLICT (user_id, recording_id) DO UPDATE SET found_on = least(found_on.found_on, excluded.found_on)
                SQL, ['user' => $user->toString(), 'recording' => $recording, 'found_on' => $addedAt->format(\DATE_ATOM)]);
        }
    }
}
