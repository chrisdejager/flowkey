<?php

declare(strict_types=1);

namespace App\Library\Application\Query;

use App\Library\Domain\Playlist\UnknownPlaylist;
use App\Library\Domain\PlaylistId;
use App\Library\Domain\PlaylistReference;
use App\Shared\Domain\UserId;

interface PlaylistsQuery
{
    /**
     * A page of the user's indexed playlists, by name (case-insensitive), from $offset on: those whose name holds
     * $search (case-insensitive; '' for all). The index holds a playlist only once it is read with its items.
     */
    public function page(UserId $user, string $search, int $offset, int $limit): PlaylistPage;

    /**
     * Her playlists with these ids, in the order given; an id that is not one of hers is left out.
     *
     * @param list<PlaylistId> $ids
     *
     * @return list<PlaylistSummary>
     */
    public function byIds(UserId $user, array $ids): array;

    /**
     * How the source knows one of her playlists: what playing in that playlist needs (PlayController).
     *
     * @throws UnknownPlaylist when it is not hers
     */
    public function reference(UserId $user, PlaylistId $id): PlaylistReference;
}
