<?php

declare(strict_types=1);

namespace App\Library\Infrastructure\Dbal\Query;

/**
 * The pool of references the DJ has, in SQL (spec, Matching rules): their Liked songs plus the items of all their
 * playlists (followed and read-only too). Shared by the suggestions, the search in the DJ's library and the
 * key/BPM lookup queue, so all mean the same pool.
 */
final class PoolReferences
{
    /**
     * A subquery for a query with the user as :user: one row per reference and place, with `source`, `external_id`,
     * `liked` (true for a Liked song) and `added_at`. To pick one reference per recording, order by
     * `liked DESC, added_at DESC NULLS LAST, external_id`.
     */
    public const string SUBQUERY = <<<'SQL'
        (SELECT source, external_id, true AS liked, added_at FROM liked_song WHERE user_id = :user
         UNION ALL
         SELECT i.source, i.external_id, false, i.added_at FROM playlist_item i JOIN playlist q ON q.id = i.playlist_id WHERE q.user_id = :user)
        SQL;

    /**
     * The same pool for one reference the query already has (`$alias.source`, `$alias.external_id`), for a query that
     * starts from key/BPM and reaches the pool through the references of the few recordings that match: zero rows when
     * the DJ has the reference nowhere, else one per place, with `liked` and `added_at` as in SUBQUERY. Needs :user.
     */
    public static function placesOf(string $alias): string
    {
        return <<<SQL
            (SELECT true AS liked, l.added_at FROM liked_song l WHERE l.user_id = :user AND l.source = {$alias}.source AND l.external_id = {$alias}.external_id
             UNION ALL
             SELECT false, i.added_at FROM playlist_item i JOIN playlist q ON q.id = i.playlist_id
             WHERE q.user_id = :user AND i.source = {$alias}.source AND i.external_id = {$alias}.external_id)
            SQL;
    }
}
