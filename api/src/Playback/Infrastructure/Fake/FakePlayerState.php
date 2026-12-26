<?php

declare(strict_types=1);

namespace App\Playback\Infrastructure\Fake;

use App\Playback\Domain\PlaylistContext;
use App\Playback\Domain\TrackReference;

/**
 * What the fake player was told last, for one user: the track and the playlist it plays in, and where it was at a
 * moment (milliseconds since the epoch), playing or paused. While it plays, the position counts on with the clock.
 */
final readonly class FakePlayerState
{
    public function __construct(
        public TrackReference $track,
        public ?PlaylistContext $in,
        public int $positionMs,
        public int $atMs,
        public bool $playing,
    ) {
    }

    public function positionAt(int $nowMs): int
    {
        return $this->playing ? $this->positionMs + $nowMs - $this->atMs : $this->positionMs;
    }

    public function pausedAt(int $nowMs): self
    {
        return new self($this->track, $this->in, $this->positionAt($nowMs), $nowMs, false);
    }

    public function movedTo(int $positionMs, int $nowMs): self
    {
        return new self($this->track, $this->in, $positionMs, $nowMs, $this->playing);
    }
}
