<?php

declare(strict_types=1);

namespace App\Library\Infrastructure\Dbal\Query;

use App\Library\Application\Query\PlaylistPage;
use App\Library\Application\Query\PlaylistsQuery;
use App\Library\Application\Query\PlaylistSummary;
use App\Library\Domain\Playlist\UnknownPlaylist;
use App\Library\Domain\PlaylistId;
use App\Library\Domain\PlaylistReference;
use App\Library\Domain\Source;
use App\Shared\Domain\UserId;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;

final readonly class DbalPlaylistsQuery implements PlaylistsQuery
{
    public function __construct(private Connection $connection)
    {
    }

    public function page(UserId $user, string $search, int $offset, int $limit): PlaylistPage
    {
        // The DJ's library's order (source_position), playlists no read placed yet last by name. position() takes the
        // search literally, where LIKE would read % and _ as wildcards.
        $where = 'user_id = :user AND position(lower(:search) IN lower(name)) > 0';
        $parameters = ['user' => $user->toString(), 'search' => $search];
        /** @var list<array{id: string, name: string, track_count: int, editable: bool}> $rows */
        $rows = $this->connection->fetchAllAssociative(
            'SELECT id, name, track_count, '.PlaylistEditable::COLUMN.' AS editable FROM playlist WHERE '.$where
            .' ORDER BY source_position NULLS LAST, lower(name), name, id LIMIT :limit OFFSET :offset',
            [...$parameters, 'limit' => $limit, 'offset' => $offset],
            ['limit' => ParameterType::INTEGER, 'offset' => ParameterType::INTEGER],
        );
        /** @var int $total */
        $total = $this->connection->fetchOne('SELECT count(*) FROM playlist WHERE '.$where, $parameters);

        return new PlaylistPage(array_map(self::summary(...), $rows), $total);
    }

    public function byIds(UserId $user, array $ids): array
    {
        /** @var list<array{id: string, name: string, track_count: int, editable: bool}> $rows */
        $rows = $this->connection->fetchAllAssociative(
            'SELECT id, name, track_count, '.PlaylistEditable::COLUMN.' AS editable FROM playlist WHERE user_id = :user AND id IN (:ids)',
            ['user' => $user->toString(), 'ids' => array_map(static fn (PlaylistId $id): string => $id->toString(), $ids)],
            ['ids' => ArrayParameterType::STRING],
        );
        $byId = array_column(array_map(self::summary(...), $rows), null, 'id');

        return array_values(array_filter(array_map(static fn (PlaylistId $id): ?PlaylistSummary => $byId[$id->toString()] ?? null, $ids)));
    }

    /** @param array{id: string, name: string, track_count: int, editable: bool} $row */
    private static function summary(array $row): PlaylistSummary
    {
        return new PlaylistSummary($row['id'], $row['name'], $row['track_count'], $row['editable']);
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

    public function byReference(UserId $user, string $source, string $externalId): ?PlaylistSummary
    {
        /** @var array{id: string, name: string, track_count: int, editable: bool}|false $row */
        $row = $this->connection->fetchAssociative(
            'SELECT id, name, track_count, '.PlaylistEditable::COLUMN.' AS editable FROM playlist WHERE user_id = :user AND source = :source AND external_id = :external',
            ['user' => $user->toString(), 'source' => $source, 'external' => $externalId],
        );

        return false === $row ? null : self::summary($row);
    }
}
