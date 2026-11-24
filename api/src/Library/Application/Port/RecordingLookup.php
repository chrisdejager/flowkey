<?php

declare(strict_types=1);

namespace App\Library\Application\Port;

use App\Library\Domain\RecordingId;
use App\Library\Domain\TrackReference;

/** What a provider gets to find a recording's key and BPM by: a source reference, the ISRC, title and artists. */
final readonly class RecordingLookup
{
    /** @param list<string> $artists */
    public function __construct(
        public RecordingId $recording,
        public TrackReference $reference,
        public ?string $isrc,
        public string $title,
        public array $artists,
    ) {
    }
}
