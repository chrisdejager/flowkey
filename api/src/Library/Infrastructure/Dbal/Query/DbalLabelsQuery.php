<?php

declare(strict_types=1);

namespace App\Library\Infrastructure\Dbal\Query;

use App\Library\Application\Query\LabelPlaylistView;
use App\Library\Application\Query\LabelsQuery;
use App\Library\Application\Query\LabelView;
use App\Library\Domain\UserId;
use Doctrine\DBAL\Connection;

final readonly class DbalLabelsQuery implements LabelsQuery
{
    public function __construct(private Connection $connection)
    {
    }

    public function forUser(UserId $user): array
    {
        /** @var list<array{id: string, name: string, playlist_id: string|null, playlist_name: string|null}> $rows */
        $rows = $this->connection->fetchAllAssociative(<<<'SQL'
            SELECT l.id, l.name, p.id AS playlist_id, p.name AS playlist_name
            FROM label l
            LEFT JOIN label_playlist lp ON lp.label_id = l.id
            LEFT JOIN playlist p ON p.id = lp.playlist_id
            WHERE l.user_id = :user
            ORDER BY l.sort_order, l.id, lower(p.name), p.name, p.id
            SQL, ['user' => $user->toString()]);

        $labels = [];
        foreach ($rows as $row) {
            $labels[$row['id']] ??= ['name' => $row['name'], 'playlists' => []];
            if (null !== $row['playlist_id'] && null !== $row['playlist_name']) {
                $labels[$row['id']]['playlists'][] = new LabelPlaylistView($row['playlist_id'], $row['playlist_name']);
            }
        }

        return array_map(
            static fn (string $id, array $label): LabelView => new LabelView($id, $label['name'], $label['playlists']),
            array_keys($labels),
            $labels,
        );
    }
}
