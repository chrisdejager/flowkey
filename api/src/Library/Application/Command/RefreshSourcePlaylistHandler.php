<?php

declare(strict_types=1);

namespace App\Library\Application\Command;

use App\Library\Application\Port\CurrentUser;
use App\Library\Application\Sync\PlaylistIndexSync;
use App\Library\Domain\Playlist\PlaylistRepository;
use App\Library\Domain\PlaylistId;

final readonly class RefreshSourcePlaylistHandler
{
    public function __construct(private CurrentUser $user, private PlaylistRepository $playlists, private PlaylistIndexSync $sync)
    {
    }

    public function __invoke(RefreshSourcePlaylist $command): void
    {
        $user = $this->user->id();
        $playlist = $this->playlists->get($user, PlaylistId::fromString($command->playlistId));

        $this->sync->syncOne($user, $playlist->reference());
    }
}
