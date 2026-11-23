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

    public function byIsrc(string $isrc): ?RecordingId
    {
        // Not unique: should a source give one ISRC to two songs, the oldest recording wins (least confident decision 4).
        return self::id($this->connection->fetchOne('SELECT id FROM recording WHERE isrc = :isrc ORDER BY id LIMIT 1', ['isrc' => $isrc]));
    }

    public function add(RecordingId $id, SourceTrack $track): void
    {
        $this->connection->transactional(function () use ($id, $track): void {
            // text[] from a JSON list, so an artist's name can hold any character.
            $this->connection->executeStatement(<<<'SQL'
                INSERT INTO recording (id, title, artists, duration_ms, isrc, release_date, release_precision)
                VALUES (:id, :title, ARRAY(SELECT jsonb_array_elements_text(CAST(:artists AS jsonb))), :duration_ms, :isrc, :release_date, :release_precision)
                SQL, [
                'id' => $id->toString(),
                'title' => $track->title,
                'artists' => json_encode($track->artists, \JSON_THROW_ON_ERROR),
                'duration_ms' => $track->durationMs,
                'isrc' => $track->isrc,
                'release_date' => $track->released?->date(),
                'release_precision' => $track->released?->precision->value,
            ]);
            $this->addReference($track->reference, $id);
        });
    }

    public function addReference(TrackReference $reference, RecordingId $recording): void
    {
        $this->connection->insert('source_reference', [
            'source' => $reference->source->value,
            'external_id' => $reference->externalId,
            'recording_id' => $recording->toString(),
        ]);
    }

    private static function id(mixed $value): ?RecordingId
    {
        return \is_string($value) ? RecordingId::fromString($value) : null;
    }
}
