<?php

declare(strict_types=1);

namespace App\Playback\Domain;

/**
 * What her player plays at the moment it was asked: the item, where it is, whether it plays or is paused, and the
 * playlist it plays in (null: on its own, or in a context that is no playlist, such as an album or her Liked songs).
 */
final readonly class NowPlaying
{
    public function __construct(public PlayingItem $item, public PositionMs $at, public bool $playing, public ?PlaylistContext $in)
    {
    }
}
