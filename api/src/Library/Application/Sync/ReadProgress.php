<?php

declare(strict_types=1);

namespace App\Library\Application\Sync;

/** What a step of a library read reports as it goes (PlaylistIndexSync::readStep), so she sees how far it is. */
interface ReadProgress
{
    /** The step listed her playlists: every step does. */
    public function listed(int $playlists): void;

    /** The first $count playlists of the listing are read, also when a step walks past them unchanged. */
    public function playlistsRead(int $count): void;

    public function likedSongsRead(): void;
}
