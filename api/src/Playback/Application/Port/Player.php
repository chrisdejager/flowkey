<?php

declare(strict_types=1);

namespace App\Playback\Application\Port;

use App\Playback\Domain\PlaylistContext;
use App\Playback\Domain\PositionMs;
use App\Playback\Domain\TrackReference;

/**
 * The one-way remote control of her player: it only receives commands and never reports what is playing.
 * Every method throws NoActiveDevice when the source has no device to play on.
 */
interface Player
{
    /** In a playlist ($in) the track plays as part of it, so the playlist and its transitions go on after it. */
    public function play(TrackReference $track, PositionMs $at, ?PlaylistContext $in = null): void;

    public function pause(): void;

    public function seek(PositionMs $to): void;
}
