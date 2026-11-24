<?php

declare(strict_types=1);

namespace App\Library\Application\Command;

use App\Library\Application\Port\CurrentUser;
use App\Library\Domain\Label\LabelRepository;
use App\Library\Domain\Label\UnknownLabel;
use App\Library\Domain\LabelId;
use App\Library\Domain\PlaylistId;

final readonly class UnlinkLabelPlaylistHandler
{
    public function __construct(private CurrentUser $user, private LabelRepository $labels)
    {
    }

    /** @throws UnknownLabel */
    public function __invoke(UnlinkLabelPlaylist $command): void
    {
        $id = LabelId::fromString($command->labelId);
        $label = $this->labels->find($this->user->id(), $id) ?? throw new UnknownLabel($id);

        $label->unlink(PlaylistId::fromString($command->playlistId));
        $this->labels->save($label);
    }
}
