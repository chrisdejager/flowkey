<?php

declare(strict_types=1);

namespace App\AudioSources\Deezer;

use App\Library\Application\Port\RecordingLookup;
use Psr\Log\LoggerInterface;

/**
 * Finds a recording's track with a preview on Deezer: by its ISRC, and when that gives none (no ISRC, one Deezer does
 * not know, or one without a preview) by a search on its first artist and title. A search also gives other tracks, so a
 * hit counts only when its artist is one of the recording's (accents and case ignored) and its duration is within three
 * seconds; the first such hit in Deezer's order is taken (Chris, phase 3 Gate 2: this refuses the spike's one wrong
 * match, another track by the same artist). Each search logs one line (`deezer_preview.searched`), to see how a
 * recording got its track.
 */
final readonly class DeezerPreviewFinder
{
    private const int DURATION_MARGIN_MS = 3000;

    public function __construct(private DeezerApi $deezer, private LoggerInterface $logger)
    {
    }

    /**
     * Null when Deezer has no track with a preview that is this recording.
     *
     * @throws DeezerUnavailable
     */
    public function find(RecordingLookup $recording): ?DeezerTrack
    {
        return (null === $recording->isrc ? null : $this->deezer->byIsrc($recording->isrc)) ?? $this->byArtistAndTitle($recording);
    }

    private function byArtistAndTitle(RecordingLookup $recording): ?DeezerTrack
    {
        $artist = $recording->artists[0] ?? '';
        if ('' === $artist || '' === $recording->title) {
            return null;
        }
        $hits = $this->deezer->search($artist, $recording->title);
        $matched = array_find($hits, static fn (DeezerTrack $hit): bool => self::matches($hit, $recording));
        $this->logger->info('deezer_preview.searched', ['recording' => $recording->recording->toString(), 'artist' => $artist, 'title' => $recording->title,
            'duration_ms' => $recording->durationMs, 'hits' => \count($hits), 'matched' => $matched?->id]);

        return $matched;
    }

    private static function matches(DeezerTrack $hit, RecordingLookup $recording): bool
    {
        return null !== $hit->durationMs && abs($hit->durationMs - $recording->durationMs) <= self::DURATION_MARGIN_MS
            && [] !== array_intersect(array_map(self::folded(...), $hit->artists), array_map(self::folded(...), $recording->artists));
    }

    /** In small letters without accents: RÜFÜS and Rufus, Møme and MOME. */
    private static function folded(string $name): string
    {
        $folded = transliterator_transliterate('NFKD; [:Nonspacing Mark:] Remove; Latin-ASCII; Lower', $name);
        \assert(false !== $folded);

        return $folded;
    }
}
