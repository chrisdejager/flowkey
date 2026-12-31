<?php

declare(strict_types=1);

namespace App\Library\Application\Sync;

use App\Library\Application\Port\SourcePlaylist;
use App\Library\Application\Port\SourcePlaylistPage;

/**
 * Where a library read is (PlaylistIndexSync::readStep), so the DJ's next step goes on from there and the DJ sees how far it is:
 * first the listing of the DJ's playlists, kept page by page, then the playlists of that listing read one by one, then
 * their Liked songs. A read lists the DJ's playlists once.
 */
interface ReadProgress
{
    /** Where the listing of the DJ's playlists goes on in the source (0 at the start); null once it is whole. */
    public function listingOffset(): ?int;

    /** A page of the listing came: it is kept, with where the next page starts; the last page makes the listing whole. */
    public function listedPage(SourcePlaylistPage $page): void;

    /** How many playlists the whole listing holds; asked only once it is whole. */
    public function playlistsTotal(): int;

    /** @return iterable<int, SourcePlaylist> the playlists of the whole listing not read yet, in order, by their place (0 = first) */
    public function toRead(): iterable;

    /** The first $count playlists of the listing are read, also when a step walks past them unchanged. */
    public function playlistsRead(int $count): void;

    public function likedSongsRead(): void;
}
