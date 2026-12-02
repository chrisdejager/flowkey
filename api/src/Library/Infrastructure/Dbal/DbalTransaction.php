<?php

declare(strict_types=1);

namespace App\Library\Infrastructure\Dbal;

use App\Library\Application\Sync\Transaction;
use Doctrine\DBAL\Connection;

/** The connection is shared with the ORM, so a playlist's flush inside the closure joins this transaction. */
final readonly class DbalTransaction implements Transaction
{
    public function __construct(private Connection $connection)
    {
    }

    public function run(\Closure $work): mixed
    {
        return $this->connection->transactional($work);
    }
}
