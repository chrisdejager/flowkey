<?php

declare(strict_types=1);

namespace App\AudioSources\Deezer;

use App\Library\Application\Port\RecordingLookup;
use Psr\Log\LoggerInterface;

/**
 * Finds a recording's track with a preview on Deezer: by its ISRC, and when that gives none (no ISRC, one Deezer does
 * not know, or one without a preview) by a search on its first artist and title. A search also gives other tracks, so a
 * hit counts only when its artist is one of the recording's (accents and case ignored) and its duration is within three
 * seconds (Chris, phase 3 Gate 2: this refuses the spike's one wrong match, another track by the same artist, much
 * longer). Of several the closest in duration is taken, and of those as close the first in Deezer's order. The title
 * is not compared, so each search logs the one it matched (`deezer_preview.searched`): a wrong match shows there.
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
        $hits = $this->deezer->search($artist, $recording->title);
        $accepted = array_filter($hits, static fn (DeezerTrack $hit): bool => self::matches($hit, $recording));
        usort($accepted, static fn (DeezerTrack $one, DeezerTrack $other): int => self::apart($one, $recording) <=> self::apart($other, $recording));
        $matched = $accepted[0] ?? null;
        $this->logger->info('deezer_preview.searched', ['recording' => $recording->recording->toString(), 'artist' => $artist, 'title' => $recording->title,
            'duration_ms' => $recording->durationMs, 'hits' => \count($hits), 'matched' => $matched?->id,
            'matched_title' => $matched?->title]);

        return $matched;
    }

    private static function matches(DeezerTrack $hit, RecordingLookup $recording): bool
    {
        return self::apart($hit, $recording) <= self::DURATION_MARGIN_MS
            && [] !== array_intersect(self::folded($hit->artists), self::folded($recording->artists));
    }

    /** How far apart in duration, in ms; a hit without one is as far as can be. */
    private static function apart(DeezerTrack $hit, RecordingLookup $recording): int
    {
        return null === $hit->durationMs ? \PHP_INT_MAX : abs($hit->durationMs - $recording->durationMs);
    }

    /**
     * The names to compare; one that folds to nothing is left out, as it would equal any other such name.
     *
     * @param list<string> $names
     *
     * @return array<string>
     */
    private static function folded(array $names): array
    {
        return array_filter(array_map(self::fold(...), $names), static fn (string $name): bool => '' !== $name);
    }

    /** In small letters without accents: RÜFÜS and Rufus, Møme and MOME. */
    private static function fold(string $name): string
    {
        $folded = transliterator_transliterate('NFKD; [:Nonspacing Mark:] Remove; Latin-ASCII; Lower', $name);
        \assert(false !== $folded);

        return trim($folded);
    }
}
