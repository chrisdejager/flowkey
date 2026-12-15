<?php

declare(strict_types=1);

namespace App\Account\Infrastructure\Dbal;

use App\Account\Application\Query\UserQuery;
use App\Shared\Domain\UserId;
use Doctrine\DBAL\Connection;

final readonly class DbalUserQuery implements UserQuery
{
    public function __construct(private Connection $connection)
    {
    }

    public function displayName(UserId $user): ?string
    {
        $name = $this->connection->fetchOne('SELECT display_name FROM app_user WHERE id = :id', ['id' => $user->toString()]);

        return \is_string($name) ? $name : null;
    }
}
