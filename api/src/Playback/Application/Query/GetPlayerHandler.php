<?php

declare(strict_types=1);

namespace App\Playback\Application\Query;

use App\Playback\Application\Port\Player;
use App\Playback\Domain\NowPlaying;

/** What the DJ's player plays now (GET /api/player): one question to the source, asked at their moment, never on a timer. */
final readonly class GetPlayerHandler
{
    public function __construct(private Player $player)
    {
    }

    public function __invoke(): ?NowPlaying
    {
        return $this->player->now();
    }
}
