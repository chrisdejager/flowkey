<?php

declare(strict_types=1);

namespace App\Library\Application\Port;

/**
 * One page of the current user's playlists as a MusicSource lists them, in the source's order (MusicSource::playlistPage).
 * A library read lists them page by page over its steps and keeps the listing (ReadProgress::listedPage).
 */
final readonly class SourcePlaylistPage
{
    /**
     * @param list<SourcePlaylist> $playlists
     * @param int                  $total      how many playlists the source holds for the DJ now (it may change while the DJ lists)
     * @param int|null             $nextOffset where the next page starts; null on the last page
     */
    public function __construct(
        public array $playlists,
        public int $total,
        public ?int $nextOffset,
    ) {
    }
}
