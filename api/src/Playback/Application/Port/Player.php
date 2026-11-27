<?php

declare(strict_types=1);

namespace App\Playback\Application\Port;

use App\Playback\Domain\PositionMs;
use App\Playback\Domain\TrackReference;

/**
 * The one-way remote control of her player: it only receives commands and never reports what is playing.
 * Every method throws NoActiveDevice when the source has no device to play on.
 */
interface Player
{
    public function play(TrackReference $track, PositionMs $at): void;

    public function pause(): void;

    public function seek(PositionMs $to): void;
}
