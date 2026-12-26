<?php

declare(strict_types=1);

namespace App\Playback\UI\Http;

use App\Library\Application\Query\LibraryTrack;
use App\Library\Application\Query\PlaylistSummary;
use App\Playback\Domain\NowPlaying;

/**
 * GET /api/player: what her player plays, `playing` or `paused` at `positionMs`, and the playlist of hers it plays
 * from (null when it plays from anything else), or `nothing` (positionMs 0, no track, no playlist). The track is hers as
 * she sees it in her lists, or, not in her library (also an episode or a local file), as the source names it. The
 * device it plays on whenever the source said one, also when the bar is answered `nothing` at the end of a track.
 */
final readonly class PlayerView
{
    private function __construct(
        public string $state,
        public int $positionMs,
        public PlayerTrackView|PlayerSourceTrackView|null $track,
        public ?PlayerPlaylistView $playlist,
        public ?PlayerDeviceView $device,
    ) {
    }

    /**
     * Nothing plays when the player plays nothing, or at or past the end of the shown track's duration (also a duration
     * of 0): Spotify never answers that, the fake player does at the end of a track (it does not know what comes next),
     * so the fake stops there. $hers: her view of the track, null when it is not in her library.
     */
    public static function of(?NowPlaying $now, ?LibraryTrack $hers): self
    {
        if (null === $now) {
            return self::nothing(null);
        }
        $device = null === $now->device ? null : PlayerDeviceView::of($now->device);
        $reference = $now->item->track;
        $track = null === $reference || null === $hers ? PlayerSourceTrackView::of($now->item) : PlayerTrackView::ofHers($reference, $hers);
        if ($now->at->value >= $track->durationMs) {
            return self::nothing($device);
        }

        return new self($now->playing ? 'playing' : 'paused', $now->at->value, $track, null, $device);
    }

    /** Whether something plays for the bar: only then does it play from a playlist. */
    public function plays(): bool
    {
        return null !== $this->track;
    }

    /** The same, from the playlist of hers it plays in, as Library found it (null: none of hers). */
    public function from(?PlaylistSummary $playlist): self
    {
        return new self($this->state, $this->positionMs, $this->track, null === $playlist ? null : PlayerPlaylistView::of($playlist), $this->device);
    }

    private static function nothing(?PlayerDeviceView $device): self
    {
        return new self('nothing', 0, null, null, $device);
    }
}
