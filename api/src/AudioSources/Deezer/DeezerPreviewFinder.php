<?php

declare(strict_types=1);

namespace App\AudioSources\Deezer;

use App\Library\Application\Port\RecordingLookup;
use Psr\Log\LoggerInterface;

/**
 * Finds a recording's track with a preview on Deezer: by its ISRC, and when that gives none (no ISRC, one Deezer does
 * not know, or one without a preview) by a search on its first artist and title. A search also gives other tracks, so a
 * hit counts only when its artist is one of the recording's (accents and case ignored), its duration is within three
 * seconds (Chris, phase 3 Gate 2: this refuses the spike's one wrong match, another track by the same artist, much
 * longer) and its title is the same without what a version adds (Chris, 2026-12-30). Of several the closest in duration
 * is taken, and of those as close the first in Deezer's order. Another remix as long is still accepted, so each search
 * logs the title it matched (`deezer_preview.searched`).
 */
final readonly class DeezerPreviewFinder
{
    private const int DURATION_MARGIN_MS = 3000;
    /** Where the title itself ends and a version ("- Extended Mix", "(Live)") or a guest begins, in a folded title. */
    private const array TITLE_ENDS = [' - ', '(', '[', ' feat.', ' ft.', ' featuring '];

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
        $title = self::baseTitle($hit->title ?? '');

        return '' !== $title && $title === self::baseTitle($recording->title)
            && self::apart($hit, $recording) <= self::DURATION_MARGIN_MS
            && [] !== array_intersect(self::folded($hit->artists), self::folded($recording->artists));
    }

    /** The folded title without what a version adds; the whole one when nothing else is left, as of "(Intro)". */
    private static function baseTitle(string $title): string
    {
        $whole = preg_replace('/ +/', ' ', self::fold($title));
        \assert(null !== $whole);
        $base = $whole;
        foreach (self::TITLE_ENDS as $end) {
            $base = explode($end, $base)[0];
        }
        $base = trim($base);

        return '' === $base ? $whole : $base;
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
