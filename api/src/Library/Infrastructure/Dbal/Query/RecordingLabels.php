<?php

declare(strict_types=1);

namespace App\Library\Infrastructure\Dbal\Query;

use App\Library\Domain\Label\LabelTag;
use App\Library\Domain\LabelId;

/**
 * The labels of a recording, in SQL and back (architecture, Data: query outlines): a recording has a label when it is
 * in one of the label's playlists, under any of its source references. Shared by the playlist, the
 * suggestions and the search in the DJ's library.
 */
final class RecordingLabels
{
    /**
     * A select column "labels" for a query that has the recording as `r` and the user as :user: a JSON array of
     * [id, name] in the DJ's label order, [] when there are none.
     */
    public const string COLUMN = <<<'SQL'
        (SELECT coalesce(json_agg(json_build_array(l.id, l.name) ORDER BY l.sort_order, l.id), '[]'::json)
         FROM label l
         WHERE l.user_id = :user AND EXISTS (
             SELECT 1 FROM label_playlist lp
             JOIN playlist_item li ON li.playlist_id = lp.playlist_id
             JOIN source_reference lsr ON lsr.source = li.source AND lsr.external_id = li.external_id
             WHERE lp.label_id = l.id AND lsr.recording_id = r.id
         )) AS labels
        SQL;

    /** @return list<LabelTag> */
    public static function tags(string $json): array
    {
        /** @var list<array{string, string}> $labels */
        $labels = json_decode($json, true, flags: \JSON_THROW_ON_ERROR);

        return array_map(static fn (array $label): LabelTag => new LabelTag(LabelId::fromString($label[0]), $label[1]), $labels);
    }
}
