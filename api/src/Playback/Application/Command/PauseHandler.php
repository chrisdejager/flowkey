<?php

declare(strict_types=1);

namespace App\Playback\Application\Command;

use App\Playback\Application\Port\Player;

final readonly class PauseHandler
{
    public function __construct(private Player $player)
    {
    }

    public function __invoke(Pause $command): void
    {
        $this->player->pause();
    }
}
