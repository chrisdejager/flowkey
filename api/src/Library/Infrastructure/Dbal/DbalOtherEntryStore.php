<?php

declare(strict_types=1);

namespace App\Library\Infrastructure\Dbal;

use App\Library\Application\Port\OtherEntry;
use App\Library\Application\Port\OtherEntryKind;
use App\Library\Application\Sync\OtherEntryStore;
use App\Library\Domain\PlaylistId;
use App\Library\Domain\Position;
use Doctrine\DBAL\Connection;

final readonly class DbalOtherEntryStore implements OtherEntryStore
{
    public function __construct(private Connection $connection)
    {
    }

    public function replace(PlaylistId $playlist, array $entries): void
    {
        $this->connection->transactional(function () use ($playlist, $entries): void {
            $this->connection->executeStatement('DELETE FROM playlist_other_entry WHERE playlist_id = :playlist', ['playlist' => $playlist->toString()]);
            foreach ($entries as $entry) {
                $this->connection->insert('playlist_other_entry', ['playlist_id' => $playlist->toString(), 'position' => $entry->position->value,
                    'kind' => $entry->kind->value, 'name' => $entry->name, 'made_by' => $entry->by]);
            }
        });
    }

    public function of(PlaylistId $playlist): array
    {
        /** @var list<array{position: int, kind: string, name: string|null, made_by: string|null}> $rows */
        $rows = $this->connection->fetchAllAssociative('SELECT position, kind, name, made_by FROM playlist_other_entry WHERE playlist_id = :playlist ORDER BY position',
            ['playlist' => $playlist->toString()]);

        return array_map(static fn (array $row): OtherEntry => new OtherEntry(new Position($row['position']), OtherEntryKind::from($row['kind']),
            $row['name'], $row['made_by']), $rows);
    }
}
