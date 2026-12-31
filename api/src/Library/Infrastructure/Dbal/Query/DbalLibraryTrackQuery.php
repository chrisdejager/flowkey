<?php

declare(strict_types=1);

namespace App\Library\Infrastructure\Dbal\Query;

use App\Library\Application\Query\LibraryTrack;
use App\Library\Application\Query\LibraryTrackQuery;
use App\Shared\Domain\UserId;
use Doctrine\DBAL\Connection;

/** The DJ's library is the pool of references the DJ has (PoolReferences), with their BPM correction as in every list. */
final readonly class DbalLibraryTrackQuery implements LibraryTrackQuery
{
    public function __construct(private Connection $connection)
    {
    }

    public function byReference(UserId $user, string $source, string $externalId): ?LibraryTrack
    {
        $placesSql = PoolReferences::placesOf('sr');
        $correctionSql = CorrectedBpm::JOIN;
        $bpmSql = CorrectedBpm::BPM;
        $factorSql = CorrectedBpm::FACTOR;
        /** @var array{recording_id: string, title: string, artists: string, camelot_key: string|null, bpm: float|string|null, bpm_factor: float|string, duration_ms: int}|false $row */
        $row = $this->connection->fetchAssociative(<<<SQL
            SELECT r.id AS recording_id, r.title, array_to_json(r.artists) AS artists, af.camelot_key, {$bpmSql} AS bpm, {$factorSql}, r.duration_ms
            FROM source_reference sr
            JOIN recording r ON r.id = sr.recording_id
            LEFT JOIN audio_features af ON af.recording_id = r.id
            {$correctionSql}
            WHERE sr.source = :source AND sr.external_id = :external_id AND EXISTS (SELECT 1 FROM {$placesSql} mine)
            SQL, ['user' => $user->toString(), 'source' => $source, 'external_id' => $externalId]);
        if (false === $row) {
            return null;
        }
        /** @var list<string> $artists */
        $artists = json_decode($row['artists'], true, flags: \JSON_THROW_ON_ERROR);

        return new LibraryTrack($row['recording_id'], $row['title'], $artists, $row['camelot_key'], null === $row['bpm'] ? null : (float) $row['bpm'],
            (float) $row['bpm_factor'], $row['duration_ms']);
    }
}
