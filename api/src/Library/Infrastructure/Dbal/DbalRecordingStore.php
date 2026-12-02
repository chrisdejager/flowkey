<?php

declare(strict_types=1);

namespace App\Library\Infrastructure\Dbal;

use App\Library\Application\Port\SourceTrack;
use App\Library\Application\Sync\RecordingStore;
use App\Library\Domain\RecordingId;
use App\Library\Domain\TrackReference;
use Doctrine\DBAL\Connection;
use Symfony\Component\Uid\Uuid;

final readonly class DbalRecordingStore implements RecordingStore
{
    public function __construct(private Connection $connection)
    {
    }

    public function nextId(): RecordingId
    {
        return RecordingId::fromString(Uuid::v7()->toRfc4122());
    }

    public function byReference(TrackReference $reference): ?RecordingId
    {
        return self::id($this->connection->fetchOne(
            'SELECT recording_id FROM source_reference WHERE source = :source AND external_id = :external_id',
            ['source' => $reference->source->value, 'external_id' => $reference->externalId],
        ));
    }

    public function byReferences(array $references): array
    {
        if ([] === $references) {
            return [];
        }
        /** @var list<array{source: string, external_id: string, recording_id: string}> $rows */
        $rows = $this->connection->fetchAllAssociative(<<<'SQL'
            SELECT sr.source, sr.external_id, sr.recording_id
            FROM jsonb_to_recordset(CAST(:references AS jsonb)) AS wanted(source text, external_id text)
            JOIN source_reference sr ON sr.source = wanted.source AND sr.external_id = wanted.external_id
            SQL, ['references' => json_encode(array_map(static fn (TrackReference $reference): array => [
            'source' => $reference->source->value,
            'external_id' => $reference->externalId,
        ], $references), \JSON_THROW_ON_ERROR)]);

        $known = [];
        foreach ($rows as $row) {
            $known[$row['source'].':'.$row['external_id']] = RecordingId::fromString($row['recording_id']);
        }

        return $known;
    }

    public function byIsrcs(array $isrcs): array
    {
        if ([] === $isrcs) {
            return [];
        }
        // Not unique: should a source give one ISRC to two songs, the oldest recording wins (least confident decision 4).
        /** @var list<array{isrc: string, id: string}> $rows */
        $rows = $this->connection->fetchAllAssociative(<<<'SQL'
            SELECT DISTINCT ON (r.isrc) r.isrc, r.id
            FROM recording r
            WHERE r.isrc IN (SELECT jsonb_array_elements_text(CAST(:isrcs AS jsonb)))
            ORDER BY r.isrc, r.id
            SQL, ['isrcs' => json_encode($isrcs, \JSON_THROW_ON_ERROR)]);

        $known = [];
        foreach ($rows as $row) {
            $known[$row['isrc']] = RecordingId::fromString($row['id']);
        }

        return $known;
    }

    public function addAll(array $tracks): void
    {
        $rows = [];
        $references = [];
        foreach ($tracks as $id => $track) {
            $rows[] = [
                'id' => $id,
                'title' => $track->title,
                'artists' => $track->artists,
                'duration_ms' => $track->durationMs,
                'isrc' => $track->isrc,
                'release_date' => $track->released?->date(),
                'release_precision' => $track->released?->precision->value,
            ];
            $references[] = [$track->reference, RecordingId::fromString($id)];
        }

        // Both statements in the caller's transaction (one per playlist); text[] from a JSON list, so an artist's name
        // can hold any character.
        $this->connection->transactional(function () use ($rows, $references): void {
            $this->connection->executeStatement(<<<'SQL'
                INSERT INTO recording (id, title, artists, duration_ms, isrc, release_date, release_precision)
                SELECT incoming.id, incoming.title, ARRAY(SELECT jsonb_array_elements_text(incoming.artists)), incoming.duration_ms, incoming.isrc, incoming.release_date, incoming.release_precision
                FROM jsonb_to_recordset(CAST(:rows AS jsonb))
                    AS incoming(id uuid, title text, artists jsonb, duration_ms integer, isrc text, release_date date, release_precision text)
                SQL, ['rows' => json_encode($rows, \JSON_THROW_ON_ERROR)]);
            $this->addReferences($references);
        });
    }

    public function addReferences(array $references): void
    {
        $this->connection->executeStatement(<<<'SQL'
            INSERT INTO source_reference (source, external_id, recording_id)
            SELECT incoming.source, incoming.external_id, incoming.recording_id
            FROM jsonb_to_recordset(CAST(:rows AS jsonb)) AS incoming(source text, external_id text, recording_id uuid)
            SQL, ['rows' => json_encode(array_map(static fn (array $pair): array => [
            'source' => $pair[0]->source->value,
            'external_id' => $pair[0]->externalId,
            'recording_id' => $pair[1]->toString(),
        ], $references), \JSON_THROW_ON_ERROR)]);
    }

    private static function id(mixed $value): ?RecordingId
    {
        return \is_string($value) ? RecordingId::fromString($value) : null;
    }
}
