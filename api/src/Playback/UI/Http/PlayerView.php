<?php

declare(strict_types=1);

namespace App\Playback\UI\Http;

use App\Library\Application\Query\LibraryTrack;
use App\Playback\Domain\NowPlaying;

/**
 * GET /api/player: what her player plays, `playing` or `paused` at `positionMs`, or `nothing` (positionMs 0, no
 * track). For now a track of her library only, and neither the playlist it plays from nor the device it plays on
 * (always null).
 */
final readonly class PlayerView
{
    public null $playlist;
    public null $device;

    private function __construct(public string $state, public int $positionMs, public ?PlayerTrackView $track)
    {
        $this->playlist = null;
        $this->device = null;
    }

    /**
     * Nothing plays when the player plays nothing, an item that is no track of hers ($track null), or a position at
     * or past the track's end: Spotify never answers that, the fake player does at the end of a track (it does not know
     * what comes next), so the fake stops there.
     */
    public static function of(?NowPlaying $now, ?LibraryTrack $track): self
    {
        $reference = $now?->item->track;
        if (null === $now || null === $reference || null === $track || $now->at->value >= $track->durationMs) {
            return new self('nothing', 0, null);
        }

        return new self($now->playing ? 'playing' : 'paused', $now->at->value, PlayerTrackView::ofHers($reference, $track));
    }
}
