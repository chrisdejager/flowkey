<?php

declare(strict_types=1);

namespace App\Library\Application\Query;

/** A track of the DJ's library as the DJ sees it in their lists: the player bar's view of what plays. */
final readonly class LibraryTrack
{
    /**
     * @param list<string> $artists
     * @param string|null  $key       Camelot code; null when unknown
     * @param float|null   $bpm       corrected by the DJ's factor (spec, US10); null when unknown
     * @param float        $bpmFactor the DJ's BPM correction: 0.5 or 2, 1 when the DJ made none
     */
    public function __construct(
        public string $recordingId,
        public string $title,
        public array $artists,
        public ?string $key,
        public ?float $bpm,
        public float $bpmFactor,
        public int $durationMs,
    ) {
    }
}
