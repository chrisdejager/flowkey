<?php

declare(strict_types=1);

namespace App\Library\Infrastructure\Dbal;

use App\Library\Application\Port\RecordingLookup;
use App\Library\Application\Sync\AudioFeatureStore;
use App\Library\Domain\RecordingId;
use App\Library\Domain\Source;
use App\Library\Domain\TrackReference;
use App\Library\Domain\UserId;
use Doctrine\DBAL\Connection;

final readonly class DbalAudioFeatureStore implements AudioFeatureStore
{
    public function __construct(private Connection $connection)
    {
    }

    public function missing(UserId $user, int $limit): array
    {
        // Every reference she has (Liked songs and playlist items), one row per recording without a status: a liked
        // one first, then by recording id so batches are stable.
        /** @var list<array{id: string, source: string, external_id: string, isrc: string|null, title: string, artists: string}> $rows */
        $rows = $this->connection->fetchAllAssociative(<<<'SQL'
            SELECT id, source, external_id, isrc, title, artists FROM (
                SELECT DISTINCT ON (r.id) r.id, mine.source, mine.external_id, r.isrc, r.title, array_to_json(r.artists) AS artists, mine.liked
                FROM (
                    SELECT source, external_id, true AS liked FROM liked_song WHERE user_id = :user
                    UNION ALL
                    SELECT i.source, i.external_id, false FROM playlist_item i JOIN playlist p ON p.id = i.playlist_id WHERE p.user_id = :user
                ) mine
                JOIN source_reference sr ON sr.source = mine.source AND sr.external_id = mine.external_id
                JOIN recording r ON r.id = sr.recording_id
                WHERE NOT EXISTS (SELECT 1 FROM audio_features af WHERE af.recording_id = r.id)
                ORDER BY r.id, mine.liked DESC, mine.source, mine.external_id
            ) missing
            ORDER BY liked DESC, id
            LIMIT :limit
            SQL, ['user' => $user->toString(), 'limit' => $limit]);

        return array_map(static function (array $row): RecordingLookup {
            /** @var list<string> $artists */
            $artists = json_decode($row['artists'], true, flags: \JSON_THROW_ON_ERROR);

            return new RecordingLookup(RecordingId::fromString($row['id']), new TrackReference(Source::from($row['source']), $row['external_id']),
                $row['isrc'], $row['title'], $artists);
        }, $rows);
    }

    public function save(string $origin, array $lookedUp, array $found): void
    {
        $this->connection->transactional(function () use ($origin, $lookedUp, $found): void {
            foreach ($lookedUp as $lookup) {
                $features = $found[$lookup->recording->toString()] ?? null;
                $this->connection->executeStatement(<<<'SQL'
                    INSERT INTO audio_features (recording_id, status, camelot_key, key_origin, bpm, bpm_origin, fetched_at)
                    VALUES (:recording, :status, :key, :origin, :bpm, :origin, now())
                    ON CONFLICT (recording_id) DO NOTHING
                    SQL, [
                    'recording' => $lookup->recording->toString(),
                    'status' => null === $features ? 'not_found' : 'found',
                    'key' => $features?->key?->toString(),
                    'bpm' => $features?->bpm?->value,
                    'origin' => $origin,
                ]);
            }
        });
    }
}
