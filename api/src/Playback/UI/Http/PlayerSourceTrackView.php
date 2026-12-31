<?php

declare(strict_types=1);

namespace App\Playback\UI\Http;

use App\Playback\Domain\PlayingItem;

/**
 * The track that plays as its source names it, when it is not in the DJ's library: no recording, key or BPM. An episode
 * or a local file has no reference (source and reference null), so Flowkey cannot start it again.
 */
final readonly class PlayerSourceTrackView
{
    /** @param list<string> $artists */
    private function __construct(
        public ?string $source,
        public ?string $reference,
        public string $title,
        public array $artists,
        public int $durationMs,
        public bool $inLibrary,
    ) {
    }

    public static function of(PlayingItem $item): self
    {
        return new self($item->track?->source, $item->track?->externalId, $item->title, $item->artists, $item->durationMs, false);
    }
}
