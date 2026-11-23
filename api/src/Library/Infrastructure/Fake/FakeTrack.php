<?php

declare(strict_types=1);

namespace App\Library\Infrastructure\Fake;

/**
 * A track in the fake source: what Spotify would say about it, plus the key and BPM the fake audio feature provider
 * hands out (from the export's Key, Mode and Tempo). Values are already parsed by ExportifyImporter.
 */
final readonly class FakeTrack
{
    /**
     * @param list<string> $artists
     * @param string|null  $released "2019", "2019-03" or "2019-03-15"
     * @param string|null  $key      Camelot code, e.g. "8A"
     */
    public function __construct(
        public string $id,
        public string $title,
        public array $artists,
        public int $durationMs,
        public ?string $isrc,
        public ?string $released,
        public ?string $key,
        public ?float $bpm,
    ) {
    }
}
