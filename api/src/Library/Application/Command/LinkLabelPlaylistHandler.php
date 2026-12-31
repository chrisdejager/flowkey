<?php

declare(strict_types=1);

namespace App\Library\Application\Command;

use App\Library\Application\Port\CurrentUser;
use App\Library\Domain\Label\LabelRepository;
use App\Library\Domain\Label\UnknownLabel;
use App\Library\Domain\LabelId;
use App\Library\Domain\Playlist\PlaylistRepository;
use App\Library\Domain\Playlist\UnknownPlaylist;
use App\Library\Domain\PlaylistId;

final readonly class LinkLabelPlaylistHandler
{
    public function __construct(private CurrentUser $user, private LabelRepository $labels, private PlaylistRepository $playlists)
    {
    }

    /** @throws UnknownLabel|UnknownPlaylist */
    public function __invoke(LinkLabelPlaylist $command): void
    {
        $user = $this->user->id();
        $id = LabelId::fromString($command->labelId);
        $label = $this->labels->find($user, $id) ?? throw new UnknownLabel($id);
        $playlist = $this->playlists->get($user, PlaylistId::fromString($command->playlistId)); // the DJ's, or UnknownPlaylist

        $label->link($playlist->id());
        $this->labels->save($label);
    }
}
