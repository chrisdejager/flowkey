<?php

declare(strict_types=1);

namespace App\Library\Domain\Matching;

use App\Library\Domain\Bpm;

/**
 * Filters on label and sorts the matches (spec, Matching rules). Key and BPM are already applied by the SQL
 * pre-filter, from CamelotKey::neighbours() and Bpm::window() (least confident decision 3).
 */
final class Matcher
{
    /**
     * The candidates with a chosen label (all when none is chosen), in the order she picked. Recordings without the
     * sorted date go last. Ties are broken by ascending BPM difference to the selected track, then artist, then title;
     * closest BPM breaks its ties on newest found first, then artist, then title.
     *
     * @param list<Candidate> $candidates
     *
     * @return list<Candidate>
     */
    public function rank(Bpm $selected, array $candidates, LabelFilter $filter, SuggestionSort $sort): array
    {
        $kept = array_values(array_filter($candidates, $filter->keeps(...)));
        usort($kept, match ($sort) {
            SuggestionSort::NewestFound => static fn (Candidate $a, Candidate $b): int => self::foundOrder($selected, $a, $b),
            SuggestionSort::NewestRelease => static fn (Candidate $a, Candidate $b): int => self::releaseOrder($selected, $a, $b),
            SuggestionSort::ClosestBpm => static fn (Candidate $a, Candidate $b): int => self::bpmOrder($selected, $a, $b),
        });

        return $kept;
    }

    private static function foundOrder(Bpm $selected, Candidate $a, Candidate $b): int
    {
        return self::newestFound($a, $b) ?: self::closer($selected, $a, $b) ?: self::byName($a, $b);
    }

    private static function releaseOrder(Bpm $selected, Candidate $a, Candidate $b): int
    {
        return self::newestRelease($a, $b) ?: self::closer($selected, $a, $b) ?: self::byName($a, $b);
    }

    private static function bpmOrder(Bpm $selected, Candidate $a, Candidate $b): int
    {
        return self::closer($selected, $a, $b) ?: self::newestFound($a, $b) ?: self::byName($a, $b);
    }

    private static function closer(Bpm $selected, Candidate $a, Candidate $b): int
    {
        return $a->bpm->distanceTo($selected) <=> $b->bpm->distanceTo($selected);
    }

    private static function byName(Candidate $a, Candidate $b): int
    {
        return strcasecmp(implode(', ', $a->artists), implode(', ', $b->artists)) ?: strcasecmp($a->title, $b->title);
    }

    private static function newestFound(Candidate $a, Candidate $b): int
    {
        return match (true) {
            null === $a->foundOn && null === $b->foundOn => 0,
            null === $a->foundOn => 1,
            null === $b->foundOn => -1,
            default => $b->foundOn <=> $a->foundOn,
        };
    }

    private static function newestRelease(Candidate $a, Candidate $b): int
    {
        return match (true) {
            null === $a->released && null === $b->released => 0,
            null === $a->released => 1,
            null === $b->released => -1,
            default => $b->released->compareTo($a->released),
        };
    }
}
