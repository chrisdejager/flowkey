<?php

declare(strict_types=1);

namespace App\Account\Infrastructure\Dbal;

use App\Account\Application\Query\UserQuery;
use App\Account\Application\Query\UserView;
use App\Shared\Domain\UserId;
use Doctrine\DBAL\Connection;

final readonly class DbalUserQuery implements UserQuery
{
    public function __construct(private Connection $connection)
    {
    }

    public function user(UserId $user): ?UserView
    {
        /** @var array{display_name: string, logged_out_at: string|null}|false $row */
        $row = $this->connection->fetchAssociative(
            'SELECT display_name, logged_out_at::text AS logged_out_at FROM app_user WHERE id = :id',
            ['id' => $user->toString()],
        );

        return false === $row ? null : new UserView($row['display_name'], $row['logged_out_at']);
    }
}
