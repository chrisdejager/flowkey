<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;

/**
 * The calls to the source in table source_call (one row per call, its moment), shared by php and the worker. A record
 * also deletes what left the window, so the table holds about a day of calls (Spotify's quota: under a thousand).
 */
final readonly class DbalSourceCalls implements SourceCalls
{
    public function __construct(private Connection $connection)
    {
    }

    public function record(\DateTimeImmutable $at, \DateTimeImmutable $forgetBefore, int $calls = 1): void
    {
        // Its own transaction, a savepoint inside the DJ's command's: a record that fails (CallBudget logs it and goes
        // on) then leaves that transaction usable instead of aborted.
        $this->connection->transactional(function () use ($at, $forgetBefore, $calls): void {
            $this->connection->executeStatement('DELETE FROM source_call WHERE called_at <= :before::timestamptz', ['before' => self::moment($forgetBefore)]);
            $this->connection->executeStatement('INSERT INTO source_call (called_at) SELECT :at::timestamptz FROM generate_series(1, :calls)',
                ['at' => self::moment($at), 'calls' => $calls], ['calls' => ParameterType::INTEGER]);
        });
    }

    public function countSince(\DateTimeImmutable $since): int
    {
        /** @var int $count */
        $count = $this->connection->fetchOne('SELECT count(*) FROM source_call WHERE called_at > :since::timestamptz', ['since' => self::moment($since)]);

        return $count;
    }

    public function newestSince(\DateTimeImmutable $since, int $n): ?\DateTimeImmutable
    {
        $calledAt = $this->connection->fetchOne(<<<'SQL'
            SELECT to_char(called_at AT TIME ZONE 'UTC', 'YYYY-MM-DD"T"HH24:MI:SS.US"Z"') FROM source_call
            WHERE called_at > :since::timestamptz ORDER BY called_at DESC OFFSET :skip LIMIT 1
            SQL, ['since' => self::moment($since), 'skip' => $n - 1], ['skip' => ParameterType::INTEGER]);

        return \is_string($calledAt) ? new \DateTimeImmutable($calledAt) : null;
    }

    public function forgetAll(): void
    {
        $this->connection->executeStatement('DELETE FROM source_call');
    }

    /** To the microsecond: Doctrine's datetimetz type drops them, and calls a second apart are common. */
    private static function moment(\DateTimeImmutable $at): string
    {
        return $at->format('Y-m-d H:i:s.uP');
    }
}
