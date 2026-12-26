<?php

declare(strict_types=1);

namespace App\Playback\Application\Command;

use App\Playback\Application\Port\Player;

final readonly class ResumeHandler
{
    public function __construct(private Player $player)
    {
    }

    public function __invoke(Resume $command): void
    {
        $this->player->resume();
    }
}
