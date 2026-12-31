<?php

declare(strict_types=1);

namespace App\Playback\Domain;

/**
 * What the DJ's player plays at the moment it was asked: the item, where it is, whether it plays or is paused, the
 * playlist it plays in, and the device it plays on (null when the source does not say). Without a playlist ($in null)
 * it plays in another context (an album, an artist, the DJ's Liked songs: $inAnotherContext) or on its own.
 */
final readonly class NowPlaying
{
    public function __construct(
        public PlayingItem $item,
        public PositionMs $at,
        public bool $playing,
        public ?PlaylistContext $in,
        public bool $inAnotherContext = false,
        public ?Device $device = null,
    ) {
    }
}
