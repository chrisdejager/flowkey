<?php

declare(strict_types=1);

namespace App\Account\Infrastructure\Dbal;

use App\Account\Application\Port\UserSessions;
use App\Shared\Domain\UserId;
use Doctrine\DBAL\Connection;

final readonly class DbalUserSessions implements UserSessions
{
    public function __construct(private Connection $connection)
    {
    }

    public function loggedOut(UserId $user, \DateTimeImmutable $at): void
    {
        $this->connection->executeStatement(
            'UPDATE app_user SET logged_out_at = :at WHERE id = :id',
            ['at' => $at->format('Y-m-d H:i:s.uP'), 'id' => $user->toString()],
        );
    }
}
