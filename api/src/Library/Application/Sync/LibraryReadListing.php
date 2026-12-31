<?php

declare(strict_types=1);

namespace App\Library\Application\Sync;

use App\Library\Application\Port\SourcePlaylist;
use App\Library\Domain\LibraryRead\LibraryReadId;

/**
 * The listing of the DJ's playlists a library read keeps while it runs (sync_run_playlist): written page by page as the
 * read lists, read back by its next steps, so a read lists the DJ's playlists once. It goes when the read ends
 * (LibraryReadRepository::save of a finished read, and with the read's row).
 */
interface LibraryReadListing
{
    /**
     * Keeps $playlists at the places $from, $from + 1, … of the read's listing (0 = the first playlist); a place kept
     * before is replaced.
     *
     * @param list<SourcePlaylist> $playlists
     */
    public function keep(LibraryReadId $read, int $from, array $playlists): void;

    /** @return iterable<int, SourcePlaylist> the playlists kept from place $from on, in order, by their place */
    public function from(LibraryReadId $read, int $from): iterable;
}
