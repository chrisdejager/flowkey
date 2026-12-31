<?php

declare(strict_types=1);

namespace App\Library\Application\Query;

/**
 * Where an index item is in the source: the index numbers a playlist's tracks 0, 1, 2, … and leaves its other entries
 * out, the source counts every entry. The tracks fill the positions the other entries leave free, in order, so the
 * row numbers the DJ sees are the source's.
 */
final readonly class SourcePositions
{
    /** @param list<int> $otherEntries the positions of the playlist's other entries in the source, in order */
    public function __construct(private array $otherEntries)
    {
    }

    public function ofTrack(int $position): int
    {
        // In order: once one lies past the track, so do the rest.
        foreach ($this->otherEntries as $otherEntry) {
            if ($otherEntry <= $position) {
                ++$position;
            }
        }

        return $position;
    }
}
