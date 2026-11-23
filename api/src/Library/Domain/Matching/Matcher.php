<?php

declare(strict_types=1);

namespace App\Library\Domain\Matching;

use App\Library\Domain\Bpm;

/**
 * Sorts the matches (spec, Matching rules). Key and BPM are already applied by the SQL pre-filter, from
 * CamelotKey::neighbours() and Bpm::window() (least confident decision 3). Slice 2 has the default sort, newest found
 * first; the label filter and the other sorts follow in slice 6.
 */
final class Matcher
{
    /**
     * Newest found first, recordings without found on last; ties by ascending BPM difference to the selected track,
     * then artist, then title.
     *
     * @param list<Candidate> $candidates
     *
     * @return list<Candidate>
     */
    public function rank(Bpm $selected, array $candidates): array
    {
        usort($candidates, static fn (Candidate $a, Candidate $b): int => self::newestFound($a, $b)
            ?: $a->bpm->distanceTo($selected) <=> $b->bpm->distanceTo($selected)
            ?: strcasecmp(implode(', ', $a->artists), implode(', ', $b->artists))
            ?: strcasecmp($a->title, $b->title));

        return $candidates;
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
}
