<?php

declare(strict_types=1);

namespace App\Library\Infrastructure\Dbal\Query;

use App\Library\Application\Query\PlaylistDetail;
use App\Library\Application\Query\PlaylistDetailQuery;
use App\Library\Application\Query\OtherEntryView;
use App\Library\Application\Query\PlaylistItemView;
use App\Library\Application\Query\SourcePositions;
use App\Library\Domain\Label\LabelTag;
use App\Library\Domain\Playlist\UnknownPlaylist;
use App\Library\Domain\PlaylistId;
use App\Shared\Domain\UserId;
use Doctrine\DBAL\Connection;

final readonly class DbalPlaylistDetailQuery implements PlaylistDetailQuery
{
    public function __construct(private Connection $connection)
    {
    }

    public function get(UserId $user, PlaylistId $id): PlaylistDetail
    {
        $editableSql = PlaylistEditable::COLUMN;
        /** @var array{id: string, name: string, snapshot_id: string, editable: bool, holds_other_entries: bool, items_known: bool}|false $playlist */
        $playlist = $this->connection->fetchAssociative(
            "SELECT id, name, snapshot_id, {$editableSql} AS editable, editable AND holds_other_entries AS holds_other_entries, items_known FROM playlist WHERE id = :id AND user_id = :user",
            ['id' => $id->toString(), 'user' => $user->toString()],
        );
        if (false === $playlist) {
            throw new UnknownPlaylist($id);
        }

        $labelsSql = RecordingLabels::COLUMN;
        $correctionSql = CorrectedBpm::JOIN;
        $bpmSql = CorrectedBpm::BPM;
        $factorSql = CorrectedBpm::FACTOR;
        // Found year in UTC, like every timestamp the API hands out.
        /** @var list<array{position: int, recording_id: string, title: string, artists: string, camelot_key: string|null, bpm: float|string|null, bpm_factor: float|string, key_bpm_status: 'found'|'not_found'|'pending', found_year: int|null, duration_ms: int, source: string, external_id: string, labels: string}> $rows */
        $rows = $this->connection->fetchAllAssociative(<<<SQL
            SELECT i.position, r.id AS recording_id, r.title, array_to_json(r.artists) AS artists, af.camelot_key, {$bpmSql} AS bpm, {$factorSql}, coalesce(af.status, 'pending') AS key_bpm_status,
                   CAST(extract(year FROM f.found_on AT TIME ZONE 'UTC') AS integer) AS found_year, r.duration_ms, i.source, i.external_id,
                   {$labelsSql}
            FROM playlist_item i
            JOIN source_reference sr ON sr.source = i.source AND sr.external_id = i.external_id
            JOIN recording r ON r.id = sr.recording_id
            LEFT JOIN audio_features af ON af.recording_id = r.id
            LEFT JOIN found_on f ON f.user_id = :user AND f.recording_id = r.id
            {$correctionSql}
            WHERE i.playlist_id = :id
            ORDER BY i.position
            SQL, ['id' => $id->toString(), 'user' => $user->toString()]);

        $otherEntries = $this->otherEntries($id);
        $positions = new SourcePositions(array_map(static fn (OtherEntryView $entry): int => $entry->sourcePosition, $otherEntries));

        return new PlaylistDetail($playlist['id'], $playlist['name'], $playlist['snapshot_id'], $playlist['editable'], $playlist['holds_other_entries'], $playlist['items_known'], array_map(
            static function (array $row) use ($positions): PlaylistItemView {
                /** @var list<string> $artists */
                $artists = json_decode($row['artists'], true, flags: \JSON_THROW_ON_ERROR);

                return new PlaylistItemView($row['position'], $positions->ofTrack($row['position']), $row['recording_id'], $row['title'], $artists, $row['camelot_key'],
                    null === $row['bpm'] ? null : (float) $row['bpm'], (float) $row['bpm_factor'], $row['key_bpm_status'], $row['found_year'], $row['duration_ms'], $row['source'], $row['external_id'],
                    array_map(static fn (LabelTag $tag): string => $tag->name, RecordingLabels::tags($row['labels'])));
            },
            $rows,
        ), $otherEntries);
    }

    /** @return list<OtherEntryView> */
    private function otherEntries(PlaylistId $id): array
    {
        /** @var list<array{position: int, kind: string, name: string|null, made_by: string|null}> $rows */
        $rows = $this->connection->fetchAllAssociative('SELECT position, kind, name, made_by FROM playlist_other_entry WHERE playlist_id = :id ORDER BY position',
            ['id' => $id->toString()]);

        return array_map(static fn (array $row): OtherEntryView => new OtherEntryView($row['position'], $row['kind'], $row['name'], $row['made_by']), $rows);
    }
}
