<?php

declare(strict_types=1);

namespace App\Library\Application\Port;

use App\Library\Domain\ReleaseDate;
use App\Library\Domain\TrackReference;

/** A track as a MusicSource hands it out: in a playlist or in Liked songs, so with the moment the DJ added it there. */
final readonly class SourceTrack
{
    /** @param list<string> $artists */
    public function __construct(
        public TrackReference $reference,
        public string $title,
        public array $artists,
        public int $durationMs,
        public ?string $isrc,
        public ?ReleaseDate $released,
        public ?\DateTimeImmutable $addedAt,
    ) {
    }
}
