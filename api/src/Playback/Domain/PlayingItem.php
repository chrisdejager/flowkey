<?php

declare(strict_types=1);

namespace App\Playback\Domain;

/**
 * What the DJ's player plays, as the source names it. A track has its reference; an episode or a local file has none,
 * only its name. The source may leave the title, artists and duration out (the fake player knows only the reference):
 * the library knows them for a track of the DJ's.
 */
final readonly class PlayingItem
{
    /**
     * @param TrackReference|null $track      null: an episode or a local file, which Flowkey cannot play by reference
     * @param list<string>        $artists    a podcast's show for an episode
     * @param int                 $durationMs 0 when the source does not say
     */
    public function __construct(public ?TrackReference $track, public string $title, public array $artists, public int $durationMs)
    {
    }
}
