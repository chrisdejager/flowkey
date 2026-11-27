<?php

declare(strict_types=1);

namespace App\Library\Infrastructure\Dbal\Query;

use App\Library\Application\Query\PlaylistDetail;
use App\Library\Application\Query\PlaylistDetailQuery;
use App\Library\Application\Query\PlaylistItemView;
use App\Library\Domain\Label\LabelTag;
use App\Library\Domain\Playlist\UnknownPlaylist;
use App\Library\Domain\PlaylistId;
use App\Library\Domain\UserId;
use Doctrine\DBAL\Connection;

final readonly class DbalPlaylistDetailQuery implements PlaylistDetailQuery
{
    public function __construct(private Connection $connection)
    {
    }

    public function get(UserId $user, PlaylistId $id): PlaylistDetail
    {
        /** @var array{id: string, name: string, snapshot_id: string, editable: bool}|false $playlist */
        $playlist = $this->connection->fetchAssociative(
            'SELECT id, name, snapshot_id, editable FROM playlist WHERE id = :id AND user_id = :user',
            ['id' => $id->toString(), 'user' => $user->toString()],
        );
        if (false === $playlist) {
            throw new UnknownPlaylist($id);
        }

        $labelsSql = RecordingLabels::COLUMN;
        // Found year in UTC, like every timestamp the API hands out.
        /** @var list<array{position: int, title: string, artists: string, camelot_key: string|null, bpm: string|null, found_year: int|null, duration_ms: int, source: string, external_id: string, labels: string}> $rows */
        $rows = $this->connection->fetchAllAssociative(<<<SQL
            SELECT i.position, r.title, array_to_json(r.artists) AS artists, af.camelot_key, af.bpm,
                   CAST(extract(year FROM f.found_on AT TIME ZONE 'UTC') AS integer) AS found_year, r.duration_ms, i.source, i.external_id,
                   {$labelsSql}
            FROM playlist_item i
            JOIN source_reference sr ON sr.source = i.source AND sr.external_id = i.external_id
            JOIN recording r ON r.id = sr.recording_id
            LEFT JOIN audio_features af ON af.recording_id = r.id
            LEFT JOIN found_on f ON f.user_id = :user AND f.recording_id = r.id
            WHERE i.playlist_id = :id
            ORDER BY i.position
            SQL, ['id' => $id->toString(), 'user' => $user->toString()]);

        return new PlaylistDetail($playlist['id'], $playlist['name'], $playlist['snapshot_id'], $playlist['editable'], array_map(
            static function (array $row): PlaylistItemView {
                /** @var list<string> $artists */
                $artists = json_decode($row['artists'], true, flags: \JSON_THROW_ON_ERROR);

                return new PlaylistItemView($row['position'], $row['title'], $artists, $row['camelot_key'],
                    null === $row['bpm'] ? null : (float) $row['bpm'], $row['found_year'], $row['duration_ms'], $row['source'], $row['external_id'],
                    array_map(static fn (LabelTag $tag): string => $tag->name, RecordingLabels::tags($row['labels'])));
            },
            $rows,
        ));
    }
}
