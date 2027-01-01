<?php

declare(strict_types=1);

namespace App\Library\Application\Query;

/** One track a search in the DJ's library finds, as the UI shows it: as a SuggestionView, but its key and BPM can be unknown. */
final readonly class FoundTrackView
{
    /**
     * @param string       $recordingId our id of the recording, for the DJ's BPM correction
     * @param list<string> $artists
     * @param string|null  $key        Camelot code; null when unknown
     * @param float|null   $bpm        corrected by the DJ's factor (spec, US10); null when unknown
     * @param float        $bpmFactor  the DJ's BPM correction: 0.5 or 2, 1 when the DJ made none
     * @param string|null  $released   as precise as the source gives it, as in a SuggestionView; null when unknown
     * @param list<string> $labels     the names of its labels, in the DJ's label order
     * @param bool         $inPlaylist whether the playlist the DJ searches for holds the recording, under any reference
     */
    public function __construct(
        public string $recordingId,
        public string $title,
        public array $artists,
        public ?string $key,
        public ?float $bpm,
        public float $bpmFactor,
        public ?int $foundYear,
        public ?string $released,
        public int $durationMs,
        public string $source,
        public string $reference,
        public array $labels,
        public bool $inPlaylist,
    ) {
    }
}
