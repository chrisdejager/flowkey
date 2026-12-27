<?php

declare(strict_types=1);

namespace App\Playback\Application\Command;

use App\Playback\Application\Port\Player;

final readonly class PlayOnHandler
{
    public function __construct(private Player $player)
    {
    }

    public function __invoke(PlayOn $command): void
    {
        $this->player->playOn($command->deviceId);
    }
}
