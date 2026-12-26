<?php

declare(strict_types=1);

namespace App\Library\Application\Query;

/** A track of her library as she sees it in her lists: the player bar's view of what plays. */
final readonly class LibraryTrack
{
    /**
     * @param list<string> $artists
     * @param string|null  $key       Camelot code; null when unknown
     * @param float|null   $bpm       corrected by her factor (spec, US10); null when unknown
     * @param float        $bpmFactor her BPM correction: 0.5 or 2, 1 when she made none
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
