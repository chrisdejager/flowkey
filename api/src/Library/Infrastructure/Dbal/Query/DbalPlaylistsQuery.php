<?php

declare(strict_types=1);

namespace App\Library\Infrastructure\Dbal\Query;

use App\Library\Application\Query\PlaylistsQuery;
use App\Library\Application\Query\PlaylistSummary;
use App\Library\Domain\Playlist\UnknownPlaylist;
use App\Library\Domain\PlaylistId;
use App\Library\Domain\PlaylistReference;
use App\Library\Domain\Source;
use App\Shared\Domain\UserId;
use Doctrine\DBAL\Connection;

final readonly class DbalPlaylistsQuery implements PlaylistsQuery
{
    public function __construct(private Connection $connection)
    {
    }

    public function forUser(UserId $user): array
    {
        /** @var list<array{id: string, name: string, track_count: int, editable: bool}> $rows */
        $rows = $this->connection->fetchAllAssociative(
            'SELECT id, name, track_count, '.PlaylistEditable::COLUMN.' AS editable FROM playlist WHERE user_id = :user ORDER BY lower(name), name, id',
            ['user' => $user->toString()],
        );

        return array_map(
            static fn (array $row): PlaylistSummary => new PlaylistSummary($row['id'], $row['name'], $row['track_count'], $row['editable']),
            $rows,
        );
    }

    public function reference(UserId $user, PlaylistId $id): PlaylistReference
    {
        /** @var array{source: string, external_id: string}|false $row */
        $row = $this->connection->fetchAssociative(
            'SELECT source, external_id FROM playlist WHERE id = :id AND user_id = :user',
            ['id' => $id->toString(), 'user' => $user->toString()],
        );

        return false === $row ? throw new UnknownPlaylist($id) : new PlaylistReference(Source::from($row['source']), $row['external_id']);
    }
}
