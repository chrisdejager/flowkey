<?php

declare(strict_types=1);

namespace App\Playback\UI\Http;

use App\Library\Application\Query\LibraryTrack;
use App\Library\Application\Query\PlaylistSummary;
use App\Playback\Domain\NowPlaying;

/**
 * GET /api/player: what the DJ's player plays, `playing` or `paused` at `positionMs`, and the playlist of theirs it
 * plays from (null when it plays from anything else), or `nothing` (positionMs 0, no track, no playlist). The track is
 * the DJ's as the DJ sees it in their lists, or, not in their library (also an episode or a local file), as the source
 * names it. The device it plays on whenever the source said one, also when the bar is answered `nothing` at the end of
 * a track.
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
     * of 0): the fake player answers that at the end of a track (it does not know what comes next), so it stops there,
     * and Spotify may for a moment before it reports the next track, so the bar asks once more (PlayerStore). $own: the DJ's view of the track, null when it is not in their library.
     */
    public static function of(?NowPlaying $now, ?LibraryTrack $own): self
    {
        if (null === $now) {
            return self::nothing(null);
        }
        $device = null === $now->device ? null : PlayerDeviceView::of($now->device);
        $reference = $now->item->track;
        $track = null === $reference || null === $own ? PlayerSourceTrackView::of($now->item) : PlayerTrackView::ofOwn($reference, $own);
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

    /** The same, from the playlist of the DJ's it plays in, as Library found it (null: none of theirs). */
    public function from(?PlaylistSummary $playlist): self
    {
        return new self($this->state, $this->positionMs, $this->track, null === $playlist ? null : PlayerPlaylistView::of($playlist), $this->device);
    }

    private static function nothing(?PlayerDeviceView $device): self
    {
        return new self('nothing', 0, null, null, $device);
    }
}
