<?php

declare(strict_types=1);

namespace App\Library\Infrastructure\Dbal;

use App\Library\Application\Port\LookupAnswer;
use App\Library\Application\Port\RecordingLookup;
use App\Library\Application\Sync\AudioFeatureStore;
use App\Library\Domain\RecordingId;
use App\Library\Domain\Source;
use App\Library\Domain\TrackReference;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Types\Types;

final readonly class DbalAudioFeatureStore implements AudioFeatureStore
{
    public function __construct(private Connection $connection)
    {
    }

    public function missing(int $limit): array
    {
        // Every reference anyone has (Liked songs and playlist items; key and BPM belong to the recording, not to a
        // user), one row per recording without a status, its latest add. From now back into the past: the latest added
        // first, one without a date last, then by recording id so batches are stable.
        /** @var list<array{id: string, source: string, external_id: string, isrc: string|null, title: string, artists: string, duration_ms: int}> $rows */
        $rows = $this->connection->fetchAllAssociative(<<<'SQL'
            SELECT id, source, external_id, isrc, title, artists, duration_ms FROM (
                SELECT DISTINCT ON (r.id) r.id, pool.source, pool.external_id, r.isrc, r.title, array_to_json(r.artists) AS artists, r.duration_ms, pool.added_at
                FROM (SELECT source, external_id, added_at FROM liked_song
                      UNION ALL
                      SELECT source, external_id, added_at FROM playlist_item) pool
                JOIN source_reference sr ON sr.source = pool.source AND sr.external_id = pool.external_id
                JOIN recording r ON r.id = sr.recording_id
                WHERE NOT EXISTS (SELECT 1 FROM audio_features af WHERE af.recording_id = r.id)
                ORDER BY r.id, pool.added_at DESC NULLS LAST, pool.source, pool.external_id
            ) missing
            ORDER BY added_at DESC NULLS LAST, id
            LIMIT :limit
            SQL, ['limit' => $limit]);

        return array_map(self::lookup(...), $rows);
    }

    public function recordingWithIsrc(string $isrc): ?RecordingLookup
    {
        return $this->recordingWhere('upper(r.isrc) = upper(:isrc)', ['isrc' => $isrc]);
    }

    public function recordingByArtistAndTitle(string $artist, string $title): ?RecordingLookup
    {
        return $this->recordingWhere('lower(r.title) = lower(:title) AND EXISTS (SELECT 1 FROM unnest(r.artists) artist WHERE lower(artist) = lower(:artist))',
            ['artist' => $artist, 'title' => $title]);
    }

    /**
     * The first by id, with its first reference.
     *
     * @param array<string, string> $parameters
     */
    private function recordingWhere(string $condition, array $parameters): ?RecordingLookup
    {
        /** @var array{id: string, source: string, external_id: string, isrc: string|null, title: string, artists: string, duration_ms: int}|false $row */
        $row = $this->connection->fetchAssociative(<<<SQL
            SELECT r.id, sr.source, sr.external_id, r.isrc, r.title, array_to_json(r.artists) AS artists, r.duration_ms
            FROM recording r JOIN source_reference sr ON sr.recording_id = r.id
            WHERE {$condition}
            ORDER BY r.id, sr.source, sr.external_id
            LIMIT 1
            SQL, $parameters);

        return false === $row ? null : self::lookup($row);
    }

    /** @param array{id: string, source: string, external_id: string, isrc: string|null, title: string, artists: string, duration_ms: int} $row */
    private static function lookup(array $row): RecordingLookup
    {
        /** @var list<string> $artists */
        $artists = json_decode($row['artists'], true, flags: \JSON_THROW_ON_ERROR);

        return new RecordingLookup(RecordingId::fromString($row['id']), new TrackReference(Source::from($row['source']), $row['external_id']),
            $row['isrc'], $row['title'], $artists, $row['duration_ms']);
    }

    public function save(LookupAnswer $answer, \DateTimeImmutable $now): void
    {
        $rows = [];
        foreach ($answer->found as $recording => $features) {
            $rows[] = ['recording' => $recording, 'status' => 'found', 'key' => $features->key?->toString(), 'key_origin' => $features->keyOrigin,
                'bpm' => $features->bpm?->value, 'bpm_origin' => $features->bpmOrigin];
        }
        foreach ($answer->notFound as $recording => $origin) {
            $rows[] = ['recording' => $recording, 'status' => 'not_found', 'key' => null, 'key_origin' => $origin, 'bpm' => null, 'bpm_origin' => $origin];
        }
        if ([] === $rows) {
            return;
        }

        // One statement for the whole batch: it is all or nothing by itself. Both origin columns hold one in every row,
        // so a row can be selected by it and asked again (one-way door 11): a value not found takes the origin of the
        // other one, a recording not found the sources that said no.
        $this->connection->executeStatement(<<<'SQL'
            INSERT INTO audio_features (recording_id, status, camelot_key, key_origin, bpm, bpm_origin, fetched_at)
            SELECT r.recording, r.status, r.key, COALESCE(r.key_origin, r.bpm_origin), r.bpm, COALESCE(r.bpm_origin, r.key_origin), :now
            FROM jsonb_to_recordset(CAST(:rows AS jsonb)) AS r(recording uuid, status text, key text, key_origin text, bpm numeric, bpm_origin text)
            ON CONFLICT (recording_id) DO NOTHING
            SQL, ['rows' => json_encode($rows, \JSON_THROW_ON_ERROR), 'now' => $now], ['now' => Types::DATETIMETZ_IMMUTABLE]);
    }
}
