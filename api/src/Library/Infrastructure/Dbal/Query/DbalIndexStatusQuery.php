<?php

declare(strict_types=1);

namespace App\Library\Infrastructure\Dbal\Query;

use App\Library\Application\Query\IndexStatusQuery;
use App\Library\Application\Query\IndexStatusView;
use App\Library\Application\Query\LookupStatusView;
use App\Library\Domain\AudioLookup\AudioLookup;
use App\Shared\Domain\UserId;
use Doctrine\DBAL\Connection;

final readonly class DbalIndexStatusQuery implements IndexStatusQuery
{
    public function __construct(private Connection $connection)
    {
    }

    public function forUser(UserId $user): IndexStatusView
    {
        /** @var array{tracks: int|string, with_key_and_bpm: int|string}|false $row */
        $row = $this->connection->fetchAssociative(
            <<<'SQL'
                WITH own AS (
                    SELECT sr.recording_id
                    FROM playlist p
                    JOIN playlist_item pi ON pi.playlist_id = p.id
                    JOIN source_reference sr ON sr.source = pi.source AND sr.external_id = pi.external_id
                    WHERE p.user_id = :user
                    UNION
                    SELECT sr.recording_id
                    FROM liked_song ls
                    JOIN source_reference sr ON sr.source = ls.source AND sr.external_id = ls.external_id
                    WHERE ls.user_id = :user
                )
                SELECT count(*) AS tracks, count(af.recording_id) AS with_key_and_bpm
                FROM own
                LEFT JOIN audio_features af ON af.recording_id = own.recording_id AND af.status = 'found'
                SQL,
            ['user' => $user->toString()],
        );
        \assert(false !== $row);

        return new IndexStatusView((int) $row['tracks'], (int) $row['with_key_and_bpm'], $this->lookup());
    }

    private function lookup(): LookupStatusView
    {
        /** @var array{state: 'idle'|'looking_up'|'waiting', resumes_at: string|null}|false $row */
        $row = $this->connection->fetchAssociative(
            <<<'SQL'
                SELECT CASE WHEN state = 'idle' OR coalesce(resumes_at, updated_at) < now() - make_interval(secs => :stalls_after) THEN 'idle'
                            WHEN state = 'waiting' THEN 'waiting' ELSE 'looking_up' END AS state,
                       CASE WHEN resumes_at >= now() - make_interval(secs => :stalls_after)
                            THEN to_char(resumes_at AT TIME ZONE 'UTC', 'YYYY-MM-DD"T"HH24:MI:SS"Z"') END AS resumes_at
                FROM audio_lookup
                SQL,
            ['stalls_after' => AudioLookup::STALLS_AFTER_SECONDS],
        );
        \assert(false !== $row);

        return new LookupStatusView($row['state'], $row['resumes_at']);
    }
}
