<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure;

use App\Shared\Application\Transaction;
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

    public function isOpen(): bool
    {
        return $this->connection->isTransactionActive();
    }
}
