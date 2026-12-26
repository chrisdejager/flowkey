<?php

declare(strict_types=1);

namespace App\Playback\Domain;

/**
 * What her player plays at the moment it was asked: the item, where it is, whether it plays or is paused, and the
 * playlist it plays in. Without a playlist ($in null) it plays in another context (an album, an artist, her Liked
 * songs: $inAnotherContext) or on its own.
 */
final readonly class NowPlaying
{
    public function __construct(
        public PlayingItem $item,
        public PositionMs $at,
        public bool $playing,
        public ?PlaylistContext $in,
        public bool $inAnotherContext = false,
    ) {
    }
}
