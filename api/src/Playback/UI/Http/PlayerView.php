<?php

declare(strict_types=1);

namespace App\Playback\UI\Http;

use App\Library\Application\Query\LibraryTrack;
use App\Library\Application\Query\PlaylistSummary;
use App\Playback\Domain\NowPlaying;

/**
 * GET /api/player: what her player plays, `playing` or `paused` at `positionMs`, and the playlist of hers it plays
 * from (null when it plays from anything else), or `nothing` (positionMs 0, no track, no playlist). For now a track of
 * her library only, and not the device it plays on (always null).
 */
final readonly class PlayerView
{
    private function __construct(
        public string $state,
        public int $positionMs,
        public ?PlayerTrackView $track,
        public ?PlayerPlaylistView $playlist,
        public null $device = null,
    ) {
    }

    /**
     * Nothing plays when the player plays nothing, an item that is no track of hers ($track null), or a position at
     * or past the track's end: Spotify never answers that, the fake player does at the end of a track (it does not know
     * what comes next), so the fake stops there. $playlist: the one of hers it plays in, as Library found it.
     */
    public static function of(?NowPlaying $now, ?LibraryTrack $track, ?PlaylistSummary $playlist): self
    {
        $reference = $now?->item->track;
        if (null === $now || null === $reference || null === $track || $now->at->value >= $track->durationMs) {
            return new self('nothing', 0, null, null);
        }

        return new self($now->playing ? 'playing' : 'paused', $now->at->value, PlayerTrackView::ofHers($reference, $track),
            null === $playlist ? null : PlayerPlaylistView::of($playlist));
    }
}
