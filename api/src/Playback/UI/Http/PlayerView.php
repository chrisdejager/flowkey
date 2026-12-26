<?php

declare(strict_types=1);

namespace App\Playback\UI\Http;

use App\Library\Application\Query\LibraryTrack;
use App\Library\Application\Query\PlaylistSummary;
use App\Playback\Domain\NowPlaying;

/**
 * GET /api/player: what her player plays, `playing` or `paused` at `positionMs`, and the playlist of hers it plays
 * from (null when it plays from anything else), or `nothing` (positionMs 0, no track, no playlist). The track is hers as
 * she sees it in her lists, or, not in her library (also an episode or a local file), as the source names it. Not yet
 * the device it plays on (always null).
 */
final readonly class PlayerView
{
    private function __construct(
        public string $state,
        public int $positionMs,
        public PlayerTrackView|PlayerSourceTrackView|null $track,
        public ?PlayerPlaylistView $playlist = null,
        public null $device = null,
    ) {
    }

    /**
     * Nothing plays when the player plays nothing, or at or past the end of the track's duration: Spotify never answers
     * that, the fake player does at the end of a track (it does not know what comes next), so the fake stops there. A
     * duration of 0 (the source did not say) has no end to judge. $hers: her view of the track, null when it is not in
     * her library.
     */
    public static function of(?NowPlaying $now, ?LibraryTrack $hers): self
    {
        if (null === $now) {
            return self::nothing();
        }
        $reference = $now->item->track;
        $track = null === $reference || null === $hers ? PlayerSourceTrackView::of($now->item) : PlayerTrackView::ofHers($reference, $hers);
        if (0 < $track->durationMs && $now->at->value >= $track->durationMs) {
            return self::nothing();
        }

        return new self($now->playing ? 'playing' : 'paused', $now->at->value, $track);
    }

    /** Whether something plays for the bar: only then does it play from a playlist. */
    public function plays(): bool
    {
        return null !== $this->track;
    }

    /** The same, from the playlist of hers it plays in, as Library found it (null: none of hers). */
    public function from(?PlaylistSummary $playlist): self
    {
        return new self($this->state, $this->positionMs, $this->track, null === $playlist ? null : PlayerPlaylistView::of($playlist));
    }

    private static function nothing(): self
    {
        return new self('nothing', 0, null);
    }
}
