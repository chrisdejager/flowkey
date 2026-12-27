<?php

declare(strict_types=1);

namespace App\Playback\Application\Query;

use App\Playback\Application\Port\Player;
use App\Playback\Domain\Device;

/** Her devices (GET /api/player/devices): one question to the source each time she opens the device menu. */
final readonly class GetDevicesHandler
{
    public function __construct(private Player $player)
    {
    }

    /** @return list<Device> */
    public function __invoke(): array
    {
        return $this->player->devices();
    }
}
