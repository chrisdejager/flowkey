<?php

declare(strict_types=1);

namespace App\Library\Application\Query;

/** One item of a PlaylistDetail. The source reference is there for the UI to insert, remove and play exactly it. */
final readonly class PlaylistItemView
{
    /**
     * @param list<string> $artists
     * @param string|null  $key       Camelot code; null when unknown
     * @param int|null     $foundYear  the year of found on; null when unknown
     * @param int          $durationMs the length of the track, for the player bar's end of track
     * @param list<string> $labels    the names of its labels, in her label order
     */
    public function __construct(
        public int $position,
        public string $title,
        public array $artists,
        public ?string $key,
        public ?float $bpm,
        public ?int $foundYear,
        public int $durationMs,
        public string $source,
        public string $reference,
        public array $labels,
    ) {
    }
}
