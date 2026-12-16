<?php

declare(strict_types=1);

namespace App\Library\Infrastructure\Dbal\Query;

use App\Library\Application\Query\PlaylistsQuery;
use App\Library\Application\Query\PlaylistSummary;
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
}
