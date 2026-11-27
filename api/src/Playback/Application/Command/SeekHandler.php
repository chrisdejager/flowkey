<?php

declare(strict_types=1);

namespace App\Playback\Application\Command;

use App\Playback\Application\Port\Player;
use App\Playback\Domain\PositionMs;

final readonly class SeekHandler
{
    public function __construct(private Player $player)
    {
    }

    public function __invoke(Seek $command): void
    {
        $this->player->seek(new PositionMs($command->positionMs));
    }
}
