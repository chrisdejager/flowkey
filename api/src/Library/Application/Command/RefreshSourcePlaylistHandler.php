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
        $this->sync->syncOne($this->playlists->get($this->user->id(), PlaylistId::fromString($command->playlistId)));
    }
}
