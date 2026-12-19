<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Library\Application\Port\SourcePlaylistPage;
use App\Library\Application\Sync\InMemoryReadProgress;
use App\Library\Application\Sync\ReadProgress;

/**
 * A read's progress in memory over its steps (one instance for all of them), keeping what each step reported, in
 * order: "listed 2 from 0", "read 1", "liked songs".
 */
final class RecordingProgress implements ReadProgress
{
    /** @var list<string> */
    public array $calls = [];

    private InMemoryReadProgress $inner;

    public function __construct()
    {
        $this->inner = new InMemoryReadProgress();
    }

    public function listingOffset(): ?int
    {
        return $this->inner->listingOffset();
    }

    public function listedPage(SourcePlaylistPage $page): void
    {
        $this->calls[] = \sprintf('listed %d from %d', \count($page->playlists), $this->inner->listingOffset());
        $this->inner->listedPage($page);
    }

    public function playlistsTotal(): int
    {
        return $this->inner->playlistsTotal();
    }

    public function toRead(): iterable
    {
        return $this->inner->toRead();
    }

    public function playlistsRead(int $count): void
    {
        $this->calls[] = 'read '.$count;
        $this->inner->playlistsRead($count);
    }

    public function likedSongsRead(): void
    {
        $this->calls[] = 'liked songs';
        $this->inner->likedSongsRead();
    }
}
