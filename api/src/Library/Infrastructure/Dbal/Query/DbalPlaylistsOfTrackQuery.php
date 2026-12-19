<?php

declare(strict_types=1);

namespace App\Library\Infrastructure\Dbal\Query;

use App\Library\Application\Query\PlaylistOfTrackView;
use App\Library\Application\Query\PlaylistsOfTrackQuery;
use App\Library\Application\Query\SourcePositions;
use App\Library\Domain\Playlist\NoItemAtPosition;
use App\Library\Domain\Playlist\UnknownPlaylist;
use App\Library\Domain\PlaylistId;
use App\Library\Domain\Position;
use App\Shared\Domain\UserId;
use Doctrine\DBAL\Connection;

/** The track is the recording, so the same recording under another source id or in another playlist counts. */
final readonly class DbalPlaylistsOfTrackQuery implements PlaylistsOfTrackQuery
{
    public function __construct(private Connection $connection)
    {
    }

    public function at(UserId $user, PlaylistId $playlist, Position $position): array
    {
        $params = ['user' => $user->toString(), 'playlist' => $playlist->toString(), 'position' => $position->value];
        if (false === $this->connection->fetchOne('SELECT 1 FROM playlist WHERE id = :playlist AND user_id = :user', $params)) {
            throw new UnknownPlaylist($playlist);
        }
        $recording = $this->connection->fetchOne(<<<'SQL'
            SELECT sr.recording_id
            FROM playlist_item i
            JOIN source_reference sr ON sr.source = i.source AND sr.external_id = i.external_id
            WHERE i.playlist_id = :playlist AND i.position = :position
            SQL, $params);
        if (false === $recording) {
            throw new NoItemAtPosition($playlist, $position);
        }

        /** @var list<array{id: string, name: string, position: int, track_count: int, other_entries: string}> $rows */
        $rows = $this->connection->fetchAllAssociative(<<<'SQL'
            SELECT p.id, p.name, MIN(i.position) AS position, p.track_count,
                   array_to_json(ARRAY(SELECT o.position FROM playlist_other_entry o WHERE o.playlist_id = p.id ORDER BY o.position)) AS other_entries
            FROM source_reference sr
            JOIN playlist_item i ON i.source = sr.source AND i.external_id = sr.external_id
            JOIN playlist p ON p.id = i.playlist_id
            WHERE sr.recording_id = :recording AND p.user_id = :user AND p.id <> :playlist
            GROUP BY p.id, p.name, p.track_count
            ORDER BY lower(p.name), p.name, p.id
            SQL, $params + ['recording' => $recording]);

        return array_map(static function (array $row): PlaylistOfTrackView {
            /** @var list<int> $otherEntries */
            $otherEntries = json_decode($row['other_entries'], true, flags: \JSON_THROW_ON_ERROR);

            return new PlaylistOfTrackView($row['id'], $row['name'], $row['position'], new SourcePositions($otherEntries)->ofTrack($row['position']), $row['track_count']);
        }, $rows);
    }
}
