<?php

declare(strict_types=1);

namespace App\Library\Application\Query;

/** One track a search in her library finds, as the UI shows it: as a SuggestionView, but its key and BPM can be unknown. */
final readonly class FoundTrackView
{
    /**
     * @param string       $recordingId our id of the recording, for her BPM correction
     * @param list<string> $artists
     * @param string|null  $key        Camelot code; null when unknown
     * @param float|null   $bpm        corrected by her factor (spec, US10); null when unknown
     * @param float        $bpmFactor  her BPM correction: 0.5 or 2, 1 when she made none
     * @param list<string> $labels     the names of its labels, in her label order
     * @param bool         $inPlaylist whether the playlist she searches for holds the recording, under any reference
     */
    public function __construct(
        public string $recordingId,
        public string $title,
        public array $artists,
        public ?string $key,
        public ?float $bpm,
        public float $bpmFactor,
        public ?int $foundYear,
        public ?int $releaseYear,
        public int $durationMs,
        public string $source,
        public string $reference,
        public array $labels,
        public bool $inPlaylist,
    ) {
    }
}
