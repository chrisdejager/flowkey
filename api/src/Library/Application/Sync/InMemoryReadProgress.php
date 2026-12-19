<?php

declare(strict_types=1);

namespace App\Library\Application\Sync;

use App\Library\Application\Port\SourcePlaylist;
use App\Library\Application\Port\SourcePlaylistPage;

/**
 * A read that keeps its listing in memory, nobody follows it: the console's foreground read in one go
 * (PlaylistIndexSync::syncAll), which logs its progress instead.
 */
final class InMemoryReadProgress implements ReadProgress
{
    /** @var list<SourcePlaylist> */
    private array $listed = [];
    private ?int $listingOffset = 0;
    private int $playlistsDone = 0;

    public function listingOffset(): ?int
    {
        return $this->listingOffset;
    }

    public function listedPage(SourcePlaylistPage $page): void
    {
        array_push($this->listed, ...$page->playlists);
        $this->listingOffset = $page->nextOffset;
    }

    public function playlistsTotal(): int
    {
        return \count($this->listed);
    }

    public function toRead(): iterable
    {
        return \array_slice($this->listed, $this->playlistsDone, preserve_keys: true);
    }

    public function playlistsRead(int $count): void
    {
        $this->playlistsDone = $count;
    }

    public function likedSongsRead(): void
    {
    }
}
