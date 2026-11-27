<?php

declare(strict_types=1);

namespace App\Library\Infrastructure\Dbal\Query;

use App\Library\Application\Query\IndexStatusQuery;
use App\Library\Application\Query\IndexStatusView;
use App\Library\Domain\UserId;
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
                WITH hers AS (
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
                FROM hers
                LEFT JOIN audio_features af ON af.recording_id = hers.recording_id AND af.status = 'found'
                SQL,
            ['user' => $user->toString()],
        );
        \assert(false !== $row);

        return new IndexStatusView((int) $row['tracks'], (int) $row['with_key_and_bpm']);
    }
}
