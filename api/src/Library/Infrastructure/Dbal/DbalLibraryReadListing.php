<?php

declare(strict_types=1);

namespace App\Library\Infrastructure\Dbal;

use App\Library\Application\Port\SourcePlaylist;
use App\Library\Application\Sync\LibraryReadListing;
use App\Library\Domain\LibraryRead\LibraryReadId;
use App\Library\Domain\PlaylistReference;
use App\Library\Domain\SnapshotId;
use App\Library\Domain\Source;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;

/** The listing as rows of sync_run_playlist, one per playlist, by the read and the playlist's place (n). */
final readonly class DbalLibraryReadListing implements LibraryReadListing
{
    public function __construct(private Connection $connection)
    {
    }

    public function keep(LibraryReadId $read, int $from, array $playlists): void
    {
        foreach ($playlists as $i => $playlist) {
            $this->connection->executeStatement(<<<'SQL'
                INSERT INTO sync_run_playlist (sync_run_id, n, source, external_id, name, snapshot_id, editable, items_known, track_count)
                VALUES (:read, :n, :source, :external, :name, :snapshot, :editable, :items_known, :track_count)
                ON CONFLICT (sync_run_id, n) DO UPDATE SET source = excluded.source, external_id = excluded.external_id,
                    name = excluded.name, snapshot_id = excluded.snapshot_id, editable = excluded.editable,
                    items_known = excluded.items_known, track_count = excluded.track_count
                SQL, [
                'read' => $read->toString(),
                'n' => $from + $i,
                'source' => $playlist->reference->source->value,
                'external' => $playlist->reference->externalId,
                'name' => $playlist->name,
                'snapshot' => $playlist->snapshot->value,
                'editable' => $playlist->editable,
                'items_known' => $playlist->itemsKnown,
                'track_count' => $playlist->trackCount,
            ], ['editable' => ParameterType::BOOLEAN, 'items_known' => ParameterType::BOOLEAN]);
        }
    }

    public function from(LibraryReadId $read, int $from): iterable
    {
        /** @var list<array{n: int, source: string, external_id: string, name: string, snapshot_id: string, editable: bool, items_known: bool, track_count: int}> $rows */
        $rows = $this->connection->fetchAllAssociative(<<<'SQL'
            SELECT n, source, external_id, name, snapshot_id, editable, items_known, track_count
            FROM sync_run_playlist WHERE sync_run_id = :read AND n >= :from ORDER BY n
            SQL, ['read' => $read->toString(), 'from' => $from]);
        foreach ($rows as $row) {
            yield $row['n'] => new SourcePlaylist(new PlaylistReference(Source::from($row['source']), $row['external_id']), $row['name'],
                new SnapshotId($row['snapshot_id']), $row['editable'], $row['items_known'], $row['track_count']);
        }
    }
}
