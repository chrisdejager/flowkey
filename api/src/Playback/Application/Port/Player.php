<?php

declare(strict_types=1);

namespace App\Playback\Application\Port;

use App\Playback\Domain\Device;
use App\Playback\Domain\NowPlaying;
use App\Playback\Domain\PlaylistContext;
use App\Playback\Domain\PositionMs;
use App\Playback\Domain\TrackReference;
use App\Playback\Domain\VolumePercent;

/**
 * The remote control of the DJ's player. It sends commands, and reads what plays only at the DJ's moments: once when
 * Flowkey's window gets focus back, once when a track runs out on the bar's clock, and the DJ's devices when the DJ
 * opens the device menu. Never on a timer, never in the background.
 * Every command throws NoActiveDevice when the source has no device to play on.
 */
interface Player
{
    /** In a playlist ($in) the track plays as part of it, so the playlist and its transitions go on after it. */
    public function play(TrackReference $track, PositionMs $at, ?PlaylistContext $in = null): void;

    public function pause(): void;

    public function seek(PositionMs $to): void;

    /**
     * Go on where it paused, in the player's own context and queue: also an album, or a playlist Flowkey does not know.
     */
    public function resume(): void;

    /** What plays now, playing or paused; null when nothing plays or no device of the DJ's is active. */
    public function now(): ?NowPlaying;

    /** @return list<Device> the DJ's devices the player can play on, the active one marked; empty when no player app is open */
    public function devices(): array;

    /**
     * Move what plays to that device (one of devices()), playing or paused as it was; with nothing playing, the next
     * play goes there.
     *
     * @throws UnknownDevice when it is not among the DJ's devices (any more)
     */
    public function playOn(string $deviceId): void;

    /**
     * Set the volume of the device it plays on.
     *
     * @throws VolumeNotAllowed when that device sets its own volume
     */
    public function setVolume(VolumePercent $to): void;
}
