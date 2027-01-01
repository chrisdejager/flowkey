<?php

declare(strict_types=1);

namespace App\Library\Application\Query;

/** One item of a PlaylistDetail. The source reference is there for the UI to insert, remove, move and play exactly it. */
final readonly class PlaylistItemView
{
    /**
     * @param int          $position       its address in the index (0, 1, 2, …): what the API's item routes and commands take
     * @param int          $sourcePosition its position in the source, other entries counted: the row number the DJ sees, minus one
     * @param string       $recordingId our id of the recording, for the DJ's BPM correction
     * @param list<string> $artists
     * @param string|null  $key       Camelot code; null when unknown
     * @param 'found'|'not_found'|'pending' $keyBpmStatus whether its key and BPM were looked up: pending means not yet
     * @param float|null   $bpm       corrected by the DJ's factor (spec, US10); null when unknown
     * @param float        $bpmFactor the DJ's BPM correction: 0.5 or 2, 1 when the DJ made none
     * @param int|null     $foundYear  the year of found on; null when unknown
     * @param int          $durationMs the length of the track, for the player bar's end of track
     * @param list<string> $labels    the names of its labels, in the DJ's label order
     */
    public function __construct(
        public int $position,
        public int $sourcePosition,
        public string $recordingId,
        public string $title,
        public array $artists,
        public ?string $key,
        public ?float $bpm,
        public float $bpmFactor,
        public string $keyBpmStatus,
        public ?int $foundYear,
        public int $durationMs,
        public string $source,
        public string $reference,
        public array $labels,
    ) {
    }
}
