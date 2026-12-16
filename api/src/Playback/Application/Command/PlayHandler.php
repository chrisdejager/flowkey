<?php

declare(strict_types=1);

namespace App\Playback\Application\Command;

use App\Playback\Application\Port\Player;
use App\Playback\Domain\PlaylistContext;
use App\Playback\Domain\PositionMs;
use App\Playback\Domain\TrackReference;

final readonly class PlayHandler
{
    public function __construct(private Player $player)
    {
    }

    public function __invoke(Play $command): void
    {
        $in = null === $command->contextReference ? null : new PlaylistContext($command->contextSource ?? '', $command->contextReference);
        $this->player->play(new TrackReference($command->source, $command->reference), new PositionMs($command->positionMs), $in);
    }
}
