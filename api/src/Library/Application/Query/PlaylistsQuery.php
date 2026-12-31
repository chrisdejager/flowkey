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
     * A page of the user's indexed playlists, in the DJ's library's order, from $offset on: those whose name holds
     * $search (case-insensitive; '' for all). The index holds a playlist only once it is read with its items.
     */
    public function page(UserId $user, string $search, int $offset, int $limit): PlaylistPage;

    /**
     * The DJ's playlists with these ids, in the order given; an id that is not one of theirs is left out.
     *
     * @param list<PlaylistId> $ids
     *
     * @return list<PlaylistSummary>
     */
    public function byIds(UserId $user, array $ids): array;

    /**
     * How the source knows one of the DJ's playlists: what playing in that playlist needs (PlayController).
     *
     * @throws UnknownPlaylist when it is not the DJ's
     */
    public function reference(UserId $user, PlaylistId $id): PlaylistReference;

    /**
     * The other way round: the playlist in the DJ's index that this source knows by this id (also one of another source
     * user that the DJ follows), or null when it is not in their index (another Flowkey user's, one Flowkey has not
     * read, a source it does not know). The player bar's "from <playlist>" (GetPlayerController); plain names, as
     * LibraryTrackQuery takes them, since Playback names the source as a string.
     */
    public function byReference(UserId $user, string $source, string $externalId): ?PlaylistSummary;
}
