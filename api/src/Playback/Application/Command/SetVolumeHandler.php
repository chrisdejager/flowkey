<?php

declare(strict_types=1);

namespace App\Playback\Application\Command;

use App\Playback\Application\Port\Player;
use App\Playback\Domain\VolumePercent;

final readonly class SetVolumeHandler
{
    public function __construct(private Player $player)
    {
    }

    public function __invoke(SetVolume $command): void
    {
        $this->player->setVolume(new VolumePercent($command->percent));
    }
}
