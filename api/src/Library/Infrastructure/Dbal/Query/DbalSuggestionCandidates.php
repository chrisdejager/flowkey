<?php

declare(strict_types=1);

namespace App\Library\Infrastructure\Dbal\Query;

use App\Library\Application\Query\SuggestionCandidates;
use App\Library\Domain\Bpm;
use App\Library\Domain\BpmFactor;
use App\Library\Domain\BpmWindow;
use App\Library\Domain\CamelotKey;
use App\Library\Domain\Matching\Candidate;
use App\Library\Domain\PlaylistId;
use App\Library\Domain\RecordingId;
use App\Library\Domain\ReleaseDate;
use App\Library\Domain\ReleasePrecision;
use App\Library\Domain\Source;
use App\Library\Domain\TrackReference;
use App\Shared\Domain\UserId;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;

/**
 * The SQL pre-filter of the suggestions (architecture, Data: query outlines): the pool (the DJ's Liked songs plus every track
 * in any playlist of the DJ's, followed and read-only ones too) → recording → key/BPM found, in the key set and the BPM
 * window, minus the recordings in the source playlist. A recording under several references comes once, with the
 * reference the DJ liked last; if the DJ never liked it, the one most recently added to a playlist; then the lowest id.
 */
final readonly class DbalSuggestionCandidates implements SuggestionCandidates
{
    public function __construct(private Connection $connection)
    {
    }

    public function find(UserId $user, PlaylistId $source, array $keys, BpmWindow $window): array
    {
        $labelsSql = RecordingLabels::COLUMN;
        $placesSql = PoolReferences::placesOf('sr');
        $correctionSql = CorrectedBpm::JOIN;
        $bpmSql = CorrectedBpm::BPM;
        $factorSql = CorrectedBpm::FACTOR;
        /** @var list<array{id: string, source: string, external_id: string, title: string, artists: string, camelot_key: string, bpm: float|string, bpm_factor: float|string, found_on: string|null, release_date: string|null, release_precision: string|null, duration_ms: int, labels: string}> $rows */
        $rows = $this->connection->fetchAllAssociative(<<<SQL
            SELECT DISTINCT ON (r.id) r.id, sr.source, sr.external_id, r.title, array_to_json(r.artists) AS artists, af.camelot_key, {$bpmSql} AS bpm,
                   {$factorSql}, f.found_on, r.release_date, r.release_precision, r.duration_ms, {$labelsSql}
            FROM playlist p
            JOIN audio_features af ON af.status = 'found' AND af.camelot_key IN (:keys)
            JOIN recording r ON r.id = af.recording_id
            {$correctionSql}
            JOIN source_reference sr ON sr.recording_id = r.id AND sr.source = p.source
            JOIN LATERAL {$placesSql} pool ON true
            LEFT JOIN found_on f ON f.user_id = p.user_id AND f.recording_id = r.id
            WHERE p.id = :playlist AND p.user_id = :user AND {$bpmSql} BETWEEN :low AND :high
              AND NOT EXISTS (
                  SELECT 1 FROM playlist_item i
                  JOIN source_reference isr ON isr.source = i.source AND isr.external_id = i.external_id
                  WHERE i.playlist_id = p.id AND isr.recording_id = r.id
              )
            ORDER BY r.id, pool.liked DESC, pool.added_at DESC NULLS LAST, sr.external_id
            SQL, [
            'playlist' => $source->toString(),
            'user' => $user->toString(),
            'keys' => array_map(static fn (CamelotKey $key): string => $key->toString(), $keys),
            'low' => $window->low,
            'high' => $window->high,
        ], ['keys' => ArrayParameterType::STRING]);

        return array_map(static function (array $row): Candidate {
            /** @var list<string> $artists */
            $artists = json_decode($row['artists'], true, flags: \JSON_THROW_ON_ERROR);

            return new Candidate(
                RecordingId::fromString($row['id']),
                new TrackReference(Source::from($row['source']), $row['external_id']),
                $row['title'],
                $artists,
                CamelotKey::fromString($row['camelot_key']),
                new Bpm((float) $row['bpm']),
                null === $row['found_on'] ? null : new \DateTimeImmutable($row['found_on']),
                null === $row['release_date'] || null === $row['release_precision'] ? null
                    : ReleaseDate::fromStored($row['release_date'], ReleasePrecision::from($row['release_precision'])),
                $row['duration_ms'],
                RecordingLabels::tags($row['labels']),
                BpmFactor::NONE === (float) $row['bpm_factor'] ? null : BpmFactor::fromNumber((float) $row['bpm_factor']),
            );
        }, $rows);
    }
}
