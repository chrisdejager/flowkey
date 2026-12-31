<?php

declare(strict_types=1);

namespace App\Playback\UI\Http;

use App\Library\Application\Query\LibraryTrack;
use App\Playback\Domain\TrackReference;

/** The track that plays, as the DJ sees it in their lists: the source reference to control it, their key and corrected BPM. */
final readonly class PlayerTrackView
{
    /** @param list<string> $artists */
    private function __construct(
        public string $source,
        public string $reference,
        public string $title,
        public array $artists,
        public int $durationMs,
        public bool $inLibrary,
        public string $recordingId,
        public ?string $key,
        public ?float $bpm,
        public float $bpmFactor,
    ) {
    }

    public static function ofOwn(TrackReference $reference, LibraryTrack $track): self
    {
        return new self($reference->source, $reference->externalId, $track->title, $track->artists, $track->durationMs, true, $track->recordingId, $track->key,
            $track->bpm, $track->bpmFactor);
    }
}
