<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Library\Application\Sync\ReadProgress;

/** Keeps what a step of a library read reported, in order: "listed 3", "read 1", "liked songs". */
final class RecordingProgress implements ReadProgress
{
    /** @var list<string> */
    public array $calls = [];

    public function listed(int $playlists): void
    {
        $this->calls[] = 'listed '.$playlists;
    }

    public function playlistsRead(int $count): void
    {
        $this->calls[] = 'read '.$count;
    }

    public function likedSongsRead(): void
    {
        $this->calls[] = 'liked songs';
    }
}
