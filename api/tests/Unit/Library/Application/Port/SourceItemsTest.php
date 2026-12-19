<?php

declare(strict_types=1);

namespace App\Tests\Unit\Library\Application\Port;

use App\Library\Application\Port\OtherEntry;
use App\Library\Application\Port\OtherEntryKind;
use App\Library\Application\Port\SourceItems;
use App\Library\Application\Port\SourceTrack;
use App\Library\Domain\InvalidValue;
use App\Library\Domain\Position;
use App\Library\Domain\Source;
use App\Library\Domain\TrackReference;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class SourceItemsTest extends TestCase
{
    #[Test]
    public function every_entry_counts_tracks_and_other_entries(): void
    {
        self::assertSame(3, new SourceItems([self::track(), self::track()], [self::unavailable(1)])->entryCount());
        self::assertSame(0, new SourceItems([])->entryCount());
    }

    #[Test]
    public function other_entries_may_take_any_positions_among_the_tracks(): void
    {
        $items = new SourceItems([self::track()], [self::unavailable(0), self::unavailable(2)]);

        self::assertSame([0, 2], array_map(static fn (OtherEntry $entry): int => $entry->position->value, $items->otherEntries));
    }

    /** @return iterable<string, array{list<int>, int, string}> */
    public static function misplaced(): iterable
    {
        yield 'two at one position' => [[1, 1], 1, 'Other entries take positions in order, one each; got 1 after 1.'];
        yield 'out of order' => [[2, 1], 1, 'Other entries take positions in order, one each; got 1 after 2.'];
        yield 'past the last entry' => [[2], 1, 'An other entry at 2 lies past the playlist\'s 2 entries.'];
    }

    /** @param list<int> $positions */
    #[Test]
    #[DataProvider('misplaced')]
    public function other_entries_out_of_place_are_refused(array $positions, int $tracks, string $message): void
    {
        $this->expectException(InvalidValue::class);
        $this->expectExceptionMessage($message);

        new SourceItems(array_fill(0, $tracks, self::track()), array_map(self::unavailable(...), $positions));
    }

    #[Test]
    public function an_other_entry_holds_its_kind_name_and_who_made_it(): void
    {
        $entry = new OtherEntry(new Position(3), OtherEntryKind::Episode, 'Breathwork 12', 'The Slow Show');

        self::assertSame([3, OtherEntryKind::Episode, 'Breathwork 12', 'The Slow Show'], [$entry->position->value, $entry->kind, $entry->name, $entry->by]);
        self::assertNull(new OtherEntry(new Position(0), OtherEntryKind::LocalFile, null, null)->name);
    }

    /** @return iterable<string, array{string|null, string|null}> */
    public static function namedUnavailable(): iterable
    {
        yield 'a name' => ['Gone', null];
        yield 'who made it' => [null, 'Someone'];
    }

    #[Test]
    #[DataProvider('namedUnavailable')]
    public function an_unavailable_entry_has_no_name(?string $name, ?string $by): void
    {
        $this->expectException(InvalidValue::class);
        $this->expectExceptionMessage('An unavailable entry has no name.');

        new OtherEntry(new Position(0), OtherEntryKind::Unavailable, $name, $by);
    }

    private static function track(): SourceTrack
    {
        return new SourceTrack(new TrackReference(Source::Fake, 't1'), 'T', ['A'], 1000, null, null, null);
    }

    private static function unavailable(int $position): OtherEntry
    {
        return new OtherEntry(new Position($position), OtherEntryKind::Unavailable, null, null);
    }
}
