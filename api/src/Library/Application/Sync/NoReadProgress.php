<?php

declare(strict_types=1);

namespace App\Library\Application\Sync;

/** A read nobody follows: the console's foreground read (PlaylistIndexSync::syncAll) logs its progress instead. */
final readonly class NoReadProgress implements ReadProgress
{
    public function listed(int $playlists): void
    {
    }

    public function playlistsRead(int $count): void
    {
    }

    public function likedSongsRead(): void
    {
    }
}
