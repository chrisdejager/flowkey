<?php

declare(strict_types=1);

namespace App\Library\Infrastructure\Dbal\Query;

use App\Library\Application\Query\LibraryReadQuery;
use App\Library\Application\Query\LibraryReadView;
use App\Library\Domain\LibraryRead\ReadState;
use App\Shared\Domain\UserId;
use Doctrine\DBAL\Connection;

final readonly class DbalLibraryReadQuery implements LibraryReadQuery
{
    public function __construct(private Connection $connection)
    {
    }

    public function latest(UserId $user): ?LibraryReadView
    {
        /** @var array{state: 'queued'|'running'|'done'|'failed', finished_at: string|null, error: string|null}|false $row */
        $row = $this->connection->fetchAssociative(<<<'SQL'
            SELECT state, to_char(finished_at AT TIME ZONE 'UTC', 'YYYY-MM-DD"T"HH24:MI:SS"Z"') AS finished_at, error
            FROM sync_run WHERE user_id = :user ORDER BY queued_at DESC, id DESC LIMIT 1
            SQL, ['user' => $user->toString()]);

        return false === $row ? null : new LibraryReadView($row['state'], $row['finished_at'], $row['error']);
    }

    public function hasFinishedOnce(UserId $user): bool
    {
        return true === $this->connection->fetchOne(
            'SELECT EXISTS (SELECT 1 FROM sync_run WHERE user_id = :user AND state = :done)',
            ['user' => $user->toString(), 'done' => ReadState::Done->value],
        );
    }
}
