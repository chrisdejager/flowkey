<?php

declare(strict_types=1);

namespace App\Library\Infrastructure\Dbal\Query;

use App\Library\Application\Query\LibraryReadQuery;
use App\Library\Application\Query\LibraryReadView;
use App\Library\Domain\LibraryRead\LibraryRead;
use App\Library\Domain\LibraryRead\ReadState;
use App\Shared\Domain\UserId;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Types\Types;
use Psr\Clock\ClockInterface;

final readonly class DbalLibraryReadQuery implements LibraryReadQuery
{
    public function __construct(private Connection $connection, private ClockInterface $clock)
    {
    }

    public function latest(UserId $user): ?LibraryReadView
    {
        /**
         * @var array{state: 'queued'|'running'|'waiting'|'done'|'failed', playlists_done: int, playlists_total: int|null,
         *     playlists_listed: int, liked_songs_done: bool, finished_at: string|null, error: string|null, resumes_at: string|null}|false $row
         */
        $row = $this->connection->fetchAssociative(<<<'SQL'
            SELECT CASE WHEN stalled THEN 'failed' ELSE state END AS state, playlists_done, playlists_total, playlists_listed, liked_songs_done,
                to_char(finished_at AT TIME ZONE 'UTC', 'YYYY-MM-DD"T"HH24:MI:SS"Z"') AS finished_at,
                CASE WHEN stalled THEN 'stalled' ELSE error END AS error,
                CASE WHEN stalled THEN NULL ELSE to_char(resumes_at AT TIME ZONE 'UTC', 'YYYY-MM-DD"T"HH24:MI:SS"Z"') END AS resumes_at
            FROM (
                -- LibraryRead::hasStalled: a waiting read counts from the moment it was to go on.
                SELECT *, state IN ('queued', 'running', 'waiting') AND coalesce(resumes_at, updated_at) < :stalled_before AS stalled
                FROM sync_run WHERE user_id = :user ORDER BY queued_at DESC, id DESC LIMIT 1
            ) latest
            SQL, [
            'user' => $user->toString(),
            'stalled_before' => $this->clock->now()->modify(\sprintf('-%d seconds', LibraryRead::STALLS_AFTER_SECONDS)),
        ], ['stalled_before' => Types::DATETIMETZ_IMMUTABLE]);

        return false === $row ? null : new LibraryReadView($row['state'], $row['playlists_done'], $row['playlists_total'],
            $row['playlists_listed'], $row['liked_songs_done'], $row['finished_at'], $row['error'], $row['resumes_at']);
    }

    public function hasFinishedOnce(UserId $user): bool
    {
        return true === $this->connection->fetchOne(
            'SELECT EXISTS (SELECT 1 FROM sync_run WHERE user_id = :user AND state = :done)',
            ['user' => $user->toString(), 'done' => ReadState::Done->value],
        );
    }
}
