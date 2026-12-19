<?php

declare(strict_types=1);

namespace App\Tests\Unit\Library\Application\Query;

use App\Library\Application\Query\SourcePositions;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class SourcePositionsTest extends TestCase
{
    /** @return iterable<string, array{list<int>, list<int>}> */
    public static function playlists(): iterable
    {
        yield 'no other entries' => [[], [0, 1, 2]];
        yield 'one first' => [[0], [1, 2, 3]];
        yield 'one between' => [[1], [0, 2, 3]];
        yield 'two together' => [[1, 2], [0, 3, 4]];
        yield 'apart' => [[0, 2, 5], [1, 3, 4]];
        yield 'after the last track' => [[3, 4], [0, 1, 2]];
    }

    /**
     * @param list<int> $otherEntries the positions of the other entries in the source
     * @param list<int> $expected     the positions of the index's tracks 0, 1 and 2 in the source
     */
    #[Test]
    #[DataProvider('playlists')]
    public function a_track_takes_the_next_position_in_the_source_the_other_entries_leave_free(array $otherEntries, array $expected): void
    {
        $positions = new SourcePositions($otherEntries);

        self::assertSame($expected, array_map($positions->ofTrack(...), [0, 1, 2]));
    }
}
