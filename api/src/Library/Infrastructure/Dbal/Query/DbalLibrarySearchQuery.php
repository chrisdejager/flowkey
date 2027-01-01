<?php

declare(strict_types=1);

namespace App\Library\Infrastructure\Dbal\Query;

use App\Library\Application\Query\FoundTracksView;
use App\Library\Application\Query\FoundTrackView;
use App\Library\Application\Query\LibrarySearchQuery;
use App\Library\Application\Query\PlaylistsQuery;
use App\Library\Application\Query\SearchWords;
use App\Library\Domain\Label\LabelTag;
use App\Library\Domain\PlaylistId;
use App\Library\Domain\ReleaseDate;
use App\Library\Domain\ReleasePrecision;
use App\Shared\Domain\UserId;
use Doctrine\DBAL\Connection;

/**
 * The DJ's pool in the playlist's source → the recordings whose title and artists hold every word (SearchWords, FoldedText) →
 * the first ones by found on. Only those get their key/BPM, labels and place in the playlist, so a word that nearly every track holds stays
 * quick. A recording under several references comes once, with the reference the suggestions would give it
 * (DbalSuggestionCandidates).
 */
final readonly class DbalLibrarySearchQuery implements LibrarySearchQuery
{
    public function __construct(private Connection $connection, private PlaylistsQuery $playlists)
    {
    }

    public function find(UserId $user, PlaylistId $for, string $search): FoundTracksView
    {
        $source = $this->playlists->reference($user, $for)->source;
        $words = [];
        $conditions = [];
        foreach (SearchWords::of($search) as $n => $word) {
            $words['word'.$n] = $word;
            // position() takes the word literally, where LIKE would read % and _ as wildcards.
            $wordSql = FoldedText::of("CAST(:word{$n} AS text)");
            $conditions[] = "position({$wordSql} IN text) > 0";
        }
        $wordsSql = [] === $conditions ? 'true' : implode(' AND ', $conditions);

        $poolSql = PoolReferences::SUBQUERY;
        $textSql = FoldedText::of("title || ' ' || array_to_string(artists, ' ')");
        $labelsSql = RecordingLabels::COLUMN;
        $correctionSql = CorrectedBpm::JOIN;
        $bpmSql = CorrectedBpm::BPM;
        $factorSql = CorrectedBpm::FACTOR;
        // The year in UTC, like every timestamp the API hands out.
        /** @var list<array{id: string, title: string, artists: string, camelot_key: string|null, bpm: float|string|null, bpm_factor: float|string, found_year: int|null, release_date: string|null, release_precision: string|null, duration_ms: int, source: string, external_id: string, labels: string, in_playlist: bool, total: int}> $rows */
        $rows = $this->connection->fetchAllAssociative(<<<SQL
            WITH track AS (
                SELECT DISTINCT ON (r.id) r.id, r.title, r.artists, r.release_date, r.release_precision, r.duration_ms, sr.source, sr.external_id
                FROM {$poolSql} pool
                JOIN source_reference sr ON sr.source = pool.source AND sr.external_id = pool.external_id
                JOIN recording r ON r.id = sr.recording_id
                WHERE pool.source = :source
                ORDER BY r.id, pool.liked DESC, pool.added_at DESC NULLS LAST, sr.external_id
            ), searched AS MATERIALIZED ( -- the text once per track, not once per word
                SELECT track.*, {$textSql} AS text FROM track
            ), hit AS (
                SELECT * FROM searched WHERE {$wordsSql}
            ), first_hit AS (
                SELECT hit.*, f.found_on, count(*) OVER () AS total
                FROM hit LEFT JOIN found_on f ON f.user_id = :user AND f.recording_id = hit.id
                ORDER BY f.found_on DESC NULLS LAST, hit.title, hit.id
                LIMIT :limit
            )
            SELECT r.id, r.title, array_to_json(r.artists) AS artists, af.camelot_key, {$bpmSql} AS bpm, {$factorSql},
                   CAST(extract(year FROM r.found_on AT TIME ZONE 'UTC') AS integer) AS found_year,
                   r.release_date, r.release_precision, r.duration_ms, r.source, r.external_id, {$labelsSql},
                   EXISTS (
                       SELECT 1 FROM playlist_item i
                       JOIN source_reference isr ON isr.source = i.source AND isr.external_id = i.external_id
                       WHERE i.playlist_id = :playlist AND isr.recording_id = r.id
                   ) AS in_playlist, r.total
            FROM first_hit r
            LEFT JOIN audio_features af ON af.recording_id = r.id
            {$correctionSql}
            ORDER BY r.found_on DESC NULLS LAST, r.title, r.id
            SQL, [...$words, 'user' => $user->toString(), 'playlist' => $for->toString(), 'source' => $source->value, 'limit' => self::LIMIT]);

        return new FoundTracksView(array_map(static function (array $row): FoundTrackView {
            /** @var list<string> $artists */
            $artists = json_decode($row['artists'], true, flags: \JSON_THROW_ON_ERROR);

            return new FoundTrackView($row['id'], $row['title'], $artists, $row['camelot_key'], null === $row['bpm'] ? null : (float) $row['bpm'], (float) $row['bpm_factor'],
                $row['found_year'],
                null === $row['release_date'] || null === $row['release_precision'] ? null
                    : ReleaseDate::fromStored($row['release_date'], ReleasePrecision::from($row['release_precision']))->toSourceString(),
                $row['duration_ms'], $row['source'], $row['external_id'],
                array_map(static fn (LabelTag $tag): string => $tag->name, RecordingLabels::tags($row['labels'])), $row['in_playlist']);
        }, $rows), $rows[0]['total'] ?? 0);
    }
}
