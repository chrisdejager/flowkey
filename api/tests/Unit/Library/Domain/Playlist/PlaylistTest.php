<?php

declare(strict_types=1);

namespace App\Tests\Unit\Library\Domain\Playlist;

use App\Library\Domain\InvalidValue;
use App\Library\Domain\Playlist\ForeignTrack;
use App\Library\Domain\Playlist\ItemMismatch;
use App\Library\Domain\Playlist\NoItemAtPosition;
use App\Library\Domain\Playlist\Playlist;
use App\Library\Domain\Playlist\PlaylistChanged;
use App\Library\Domain\Playlist\PlaylistHoldsOtherEntries;
use App\Library\Domain\Playlist\PlaylistItem;
use App\Library\Domain\Playlist\PlaylistName;
use App\Library\Domain\Playlist\PlaylistNotEditable;
use App\Library\Domain\Playlist\PositionOutOfRange;
use App\Library\Domain\PlaylistId;
use App\Library\Domain\PlaylistReference;
use App\Library\Domain\Position;
use App\Library\Domain\SnapshotId;
use App\Library\Domain\Source;
use App\Library\Domain\TrackReference;
use App\Shared\Domain\UserId;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class PlaylistTest extends TestCase
{
    #[Test]
    public function from_source_holds_what_the_source_says(): void
    {
        $id = PlaylistId::fromString('019ab0c0-1111-7000-8000-000000000001');
        $user = UserId::fromString('019ab0c0-0000-7000-8000-000000000001');
        $reference = new PlaylistReference(Source::Fake, 'flowing_2025');

        $playlist = Playlist::fromSource($id, $user, $reference, 'Flowing 2025', new SnapshotId('s1'), true, false, 4, [], false);

        self::assertSame($id, $playlist->id());
        self::assertSame($user, $playlist->userId());
        self::assertSame($reference, $playlist->reference());
        self::assertSame('Flowing 2025', $playlist->name());
        self::assertSame('s1', $playlist->snapshot()->value);
        self::assertTrue($playlist->isEditable());
        self::assertFalse($playlist->itemsKnown());
        self::assertSame(4, $playlist->trackCount());
        self::assertFalse($playlist->holdsOtherEntries());
        self::assertSame(0, $playlist->version(), 'Doctrine sets the version on the first save');
        self::assertSame([], $playlist->items());
    }

    #[Test]
    public function created_empty_is_the_djs_to_change_and_holds_nothing(): void
    {
        $playlist = Playlist::createdEmpty(PlaylistId::fromString('019ab0c0-1111-7000-8000-000000000001'), UserId::fromString('019ab0c0-0000-7000-8000-000000000001'),
            new PlaylistReference(Source::Fake, 'new'), new PlaylistName(' Friday '), new SnapshotId('s0'));

        self::assertSame('019ab0c0-1111-7000-8000-000000000001', $playlist->id()->toString());
        self::assertSame('019ab0c0-0000-7000-8000-000000000001', $playlist->userId()->toString());
        self::assertSame('new', $playlist->reference()->externalId);
        self::assertSame('Friday', $playlist->name());
        self::assertSame('s0', $playlist->snapshot()->value);
        self::assertSame([true, true, false, 0, []],
            [$playlist->isEditable(), $playlist->itemsKnown(), $playlist->holdsOtherEntries(), $playlist->trackCount(), $playlist->items()]);
        $playlist->assertCanInsert(new Position(0), self::track('a'), new SnapshotId('s0'));
    }

    #[Test]
    public function replaced_by_source_takes_over_everything_but_the_identity(): void
    {
        $playlist = self::playlist(4);

        $items = [self::item(0, 't2'), self::item(1, 't1'), self::item(2, 't2')];
        $playlist->replacedBySource('Flowing 2025 (final)', new SnapshotId('s2'), false, true, 4, $items, true);

        self::assertSame('Flowing 2025 (final)', $playlist->name());
        self::assertSame('s2', $playlist->snapshot()->value);
        self::assertFalse($playlist->isEditable());
        self::assertTrue($playlist->itemsKnown());
        self::assertSame(4, $playlist->trackCount());
        self::assertTrue($playlist->holdsOtherEntries());
        self::assertSame('flowing_2025', $playlist->reference()->externalId);
        self::assertSame($items, $playlist->items());
        foreach ($items as $item) {
            self::assertSame($playlist, $item->playlist);
        }
    }

    #[Test]
    public function a_track_count_cannot_be_negative(): void
    {
        $this->expectException(InvalidValue::class);
        $this->expectExceptionMessage('A track count cannot be negative, got -1.');

        self::playlist(-1);
    }

    #[Test]
    public function a_replacement_cannot_have_a_negative_track_count_and_changes_nothing(): void
    {
        $playlist = self::playlist(4);

        try {
            $playlist->replacedBySource('Other', new SnapshotId('s2'), false, true, -1, [], false);
            self::fail('A negative track count should be refused.');
        } catch (InvalidValue) {
        }

        self::assertSame('Flowing 2025', $playlist->name());
        self::assertSame(4, $playlist->trackCount());
    }

    #[Test]
    public function duplicate_track_keeps_both_positions(): void
    {
        $items = [self::item(0, 't1'), self::item(1, 't1')];

        self::assertSame($items, self::playlist(2, $items)->items());
    }

    #[Test]
    public function an_item_knows_its_track_and_when_the_dj_added_it(): void
    {
        $item = new PlaylistItem(new Position(3), new TrackReference(Source::Fake, 't1'), new \DateTimeImmutable('2026-11-20T20:24:31+00:00'));

        self::assertSame(3, $item->position()->value);
        self::assertEquals(new TrackReference(Source::Fake, 't1'), $item->track());
        self::assertEquals(new \DateTimeImmutable('2026-11-20T20:24:31+00:00'), $item->addedAt());
        self::assertNull($item->id);
        self::assertNull($item->playlist);
    }

    /** @return iterable<string, array{list<PlaylistItem>, bool, string, 3?: bool}> */
    public static function illegalItems(): iterable
    {
        yield 'not from 0' => [[self::item(1, 't1')], true, 'Items are numbered 0, 1, 2, … in order; item 0 has position 1.'];
        yield 'a gap' => [[self::item(0, 't1'), self::item(2, 't2')], true, 'Items are numbered 0, 1, 2, … in order; item 1 has position 2.'];
        yield 'another source' => [[self::item(0, 't1'), new PlaylistItem(new Position(1), new TrackReference(Source::Spotify, 't2'), null)], true,
            'A fake playlist only holds fake tracks, got one from spotify.'];
        yield 'items not known' => [[self::item(0, 't1')], false, 'A playlist whose items are not known has no items and no other entries.'];
        yield 'other entries, items not known' => [[], false, 'A playlist whose items are not known has no items and no other entries.', true];
    }

    /** @param list<PlaylistItem> $items */
    #[Test]
    #[DataProvider('illegalItems')]
    public function refuses_items_out_of_order_or_from_another_source_and_changes_nothing(array $items, bool $itemsKnown, string $message,
        bool $holdsOtherEntries = false): void
    {
        $playlist = self::playlist(1, [self::item(0, 't0')]);
        try {
            $playlist->replacedBySource('Other', new SnapshotId('s2'), true, $itemsKnown, 2, $items, $holdsOtherEntries);
            self::fail('accepted');
        } catch (InvalidValue $e) {
            self::assertSame($message, $e->getMessage());
        }
        self::assertSame('t0', $playlist->items()[0]->track()->externalId);
        self::assertCount(1, $playlist->items());
        self::assertFalse($playlist->holdsOtherEntries());
        foreach ($items as $item) {
            self::assertNull($item->playlist, 'a refused item is not taken');
        }

        $this->expectExceptionMessage($message);
        Playlist::fromSource(PlaylistId::fromString('019ab0c0-1111-7000-8000-000000000001'), UserId::fromString('019ab0c0-0000-7000-8000-000000000001'),
            new PlaylistReference(Source::Fake, 'x'), 'X', new SnapshotId('s1'), true, $itemsKnown, 2, $items, $holdsOtherEntries);
    }

    #[Test]
    public function insert_allowed_at_any_position_from_0_to_count(): void
    {
        $playlist = self::playlist(2, [self::item(0, 't1'), self::item(1, 't2')]);

        foreach ([0, 1, 2] as $at) {
            $playlist->assertCanInsert(new Position($at), self::track('t9'), new SnapshotId('s1'));
        }

        $this->expectException(PositionOutOfRange::class);
        $this->expectExceptionMessage('Playlist 019ab0c0-1111-7000-8000-000000000001 has 2 items: a track goes at position 0 to 2, not 3.');
        $playlist->assertCanInsert(new Position(3), self::track('t9'), new SnapshotId('s1'));
    }

    #[Test]
    public function insert_refused_when_snapshot_differs(): void
    {
        $this->expectException(PlaylistChanged::class);
        $this->expectExceptionMessage('Playlist 019ab0c0-1111-7000-8000-000000000001 is at snapshot s1, not s0: it changed in the source.');

        self::playlist(0)->assertCanInsert(new Position(0), self::track('t9'), new SnapshotId('s0'));
    }

    #[Test]
    public function insert_refused_when_not_editable(): void
    {
        $this->expectException(PlaylistNotEditable::class);
        $this->expectExceptionMessage('Playlist 019ab0c0-1111-7000-8000-000000000001 cannot be changed from Flowkey.');

        self::playlist(0, editable: false)->assertCanInsert(new Position(0), self::track('t9'), new SnapshotId('s1'));
    }

    #[Test]
    public function insert_refused_when_the_items_are_not_known(): void
    {
        $this->expectException(PlaylistNotEditable::class);

        self::playlist(3, itemsKnown: false)->assertCanInsert(new Position(0), self::track('t9'), new SnapshotId('s1'));
    }

    #[Test]
    public function insert_and_remove_refused_when_it_holds_other_entries_even_for_a_stale_snapshot(): void
    {
        $playlist = self::playlist(2, [self::item(0, 't1')], holdsOtherEntries: true);
        try {
            $playlist->assertCanInsert(new Position(0), self::track('t9'), new SnapshotId('s0'));
            self::fail('accepted');
        } catch (PlaylistHoldsOtherEntries $refused) {
            self::assertSame('Playlist 019ab0c0-1111-7000-8000-000000000001 holds an entry that is no track of its source; Flowkey does not change it.',
                $refused->getMessage());
        }

        $this->expectException(PlaylistHoldsOtherEntries::class);
        $playlist->assertCanRemove(new Position(0), self::track('t1'), new SnapshotId('s0'));
    }

    #[Test]
    public function insert_refused_for_a_track_from_another_source(): void
    {
        $this->expectException(ForeignTrack::class);
        $this->expectExceptionMessage('A fake playlist only holds fake tracks, got one from spotify.');

        self::playlist(0)->assertCanInsert(new Position(0), new TrackReference(Source::Spotify, 't9'), new SnapshotId('s1'));
    }

    #[Test]
    public function inserted_shifts_later_items_down(): void
    {
        $items = [self::item(0, 't0'), self::item(1, 't1'), self::item(2, 't2')];
        $playlist = self::playlist(3, $items);

        $playlist->inserted(new Position(1), self::track('t9'), new \DateTimeImmutable('2026-11-23T10:00:00+00:00'), new SnapshotId('s2'));

        self::assertSame([[0, 't0'], [1, 't9'], [2, 't1'], [3, 't2']], self::positions($playlist));
        self::assertSame([$items[0], $items[1], $items[2]], [$playlist->items()[0], $playlist->items()[2], $playlist->items()[3]], 'the same items, moved');
        self::assertEquals(new \DateTimeImmutable('2026-11-23T10:00:00+00:00'), $playlist->items()[1]->addedAt());
        self::assertSame($playlist, $playlist->items()[1]->playlist);
        self::assertSame('s2', $playlist->snapshot()->value);
        self::assertSame(4, $playlist->trackCount());
    }

    #[Test]
    public function inserted_at_the_start_and_at_the_end(): void
    {
        $playlist = self::playlist(1, [self::item(0, 't0')]);

        $playlist->inserted(new Position(0), self::track('t8'), new \DateTimeImmutable(), new SnapshotId('s2'));
        $playlist->inserted(new Position(2), self::track('t9'), new \DateTimeImmutable(), new SnapshotId('s3'));

        self::assertSame([[0, 't8'], [1, 't0'], [2, 't9']], self::positions($playlist));
    }

    #[Test]
    public function inserted_refuses_a_place_that_does_not_exist_and_changes_nothing(): void
    {
        $playlist = self::playlist(1, [self::item(0, 't0')]);

        try {
            $playlist->inserted(new Position(2), self::track('t9'), new \DateTimeImmutable(), new SnapshotId('s2'));
            self::fail('accepted');
        } catch (PositionOutOfRange) {
        }
        try {
            $playlist->inserted(new Position(0), new TrackReference(Source::Spotify, 't9'), new \DateTimeImmutable(), new SnapshotId('s2'));
            self::fail('accepted');
        } catch (ForeignTrack) {
        }

        self::assertSame([[0, 't0']], self::positions($playlist));
        self::assertSame('s1', $playlist->snapshot()->value);
        self::assertSame(1, $playlist->trackCount());
    }

    #[Test]
    public function remove_allowed_for_the_track_at_the_position(): void
    {
        $playlist = self::playlist(2, [self::item(0, 't1'), self::item(1, 't2')]);

        $playlist->assertCanRemove(new Position(1), self::track('t2'), new SnapshotId('s1'));
        $this->expectNotToPerformAssertions();
    }

    #[Test]
    public function remove_refused_when_the_item_at_position_is_another_track(): void
    {
        $this->expectException(ItemMismatch::class);
        $this->expectExceptionMessage('Playlist 019ab0c0-1111-7000-8000-000000000001 holds t1 at position 0, not t2.');

        self::playlist(2, [self::item(0, 't1'), self::item(1, 't2')])->assertCanRemove(new Position(0), self::track('t2'), new SnapshotId('s1'));
    }

    #[Test]
    public function remove_refused_when_there_is_no_item_at_the_position(): void
    {
        $playlist = self::playlist(1, [self::item(0, 't1')]);

        $this->expectException(NoItemAtPosition::class);
        $this->expectExceptionMessage(\sprintf('Playlist %s has no item at position 1.', $playlist->id()->toString()));

        $playlist->assertCanRemove(new Position(1), self::track('t1'), new SnapshotId('s1'));
    }

    #[Test]
    public function remove_refused_when_snapshot_differs_or_not_editable(): void
    {
        $items = [self::item(0, 't1')];
        try {
            self::playlist(1, $items)->assertCanRemove(new Position(0), self::track('t1'), new SnapshotId('s0'));
            self::fail('accepted');
        } catch (PlaylistChanged) {
        }
        try {
            self::playlist(1, $items, editable: false)->assertCanRemove(new Position(0), self::track('t1'), new SnapshotId('s1'));
            self::fail('accepted');
        } catch (PlaylistNotEditable) {
        }
        $this->expectException(PlaylistNotEditable::class);
        self::playlist(3, itemsKnown: false)->assertCanRemove(new Position(0), self::track('t1'), new SnapshotId('s1'));
    }

    #[Test]
    public function removed_shifts_later_items_up(): void
    {
        $items = [self::item(0, 't0'), self::item(1, 't1'), self::item(2, 't2')];
        $playlist = self::playlist(3, $items);

        $playlist->removed(new Position(1), new SnapshotId('s2'));

        self::assertSame([[0, 't0'], [1, 't2']], self::positions($playlist));
        self::assertSame([$items[0], $items[2]], $playlist->items(), 'the same items, moved');
        self::assertSame('s2', $playlist->snapshot()->value);
        self::assertSame(2, $playlist->trackCount());
    }

    #[Test]
    public function removed_takes_one_of_two_equal_tracks(): void
    {
        $playlist = self::playlist(3, [self::item(0, 't1'), self::item(1, 't2'), self::item(2, 't1')]);

        $playlist->removed(new Position(2), new SnapshotId('s2'));

        self::assertSame([[0, 't1'], [1, 't2']], self::positions($playlist));
    }

    #[Test]
    public function removed_refuses_a_place_without_an_item_and_changes_nothing(): void
    {
        $playlist = self::playlist(1, [self::item(0, 't0')]);

        try {
            $playlist->removed(new Position(1), new SnapshotId('s2'));
            self::fail('accepted');
        } catch (NoItemAtPosition) {
        }

        self::assertSame([[0, 't0']], self::positions($playlist));
        self::assertSame('s1', $playlist->snapshot()->value);
        self::assertSame(1, $playlist->trackCount());
    }

    #[Test]
    public function move_allowed_for_the_track_at_the_position_to_any_place_in_the_playlist(): void
    {
        $playlist = self::playlist(3, [self::item(0, 't0'), self::item(1, 't1'), self::item(2, 't2')]);

        foreach ([0, 1, 2] as $to) {
            $playlist->assertCanMove(new Position(1), new Position($to), self::track('t1'), new SnapshotId('s1'));
        }

        $this->expectException(PositionOutOfRange::class);
        $this->expectExceptionMessage('Playlist 019ab0c0-1111-7000-8000-000000000001 has 3 items: a track goes at position 0 to 2, not 3.');
        $playlist->assertCanMove(new Position(1), new Position(3), self::track('t1'), new SnapshotId('s1'));
    }

    /** @return iterable<string, array{Playlist, int, string, string, class-string<\Throwable>}> */
    public static function refusedMoves(): iterable
    {
        $items = static fn (): array => [self::item(0, 't0'), self::item(1, 't1')];
        yield 'read-only' => [self::playlist(2, $items(), editable: false), 0, 't0', 's1', PlaylistNotEditable::class];
        yield 'items not known' => [self::playlist(2, itemsKnown: false), 0, 't0', 's1', PlaylistNotEditable::class];
        yield 'other entries' => [self::playlist(3, $items(), holdsOtherEntries: true), 0, 't0', 's1', PlaylistHoldsOtherEntries::class];
        yield 'another snapshot' => [self::playlist(2, $items()), 0, 't0', 's0', PlaylistChanged::class];
        yield 'no item there' => [self::playlist(2, $items()), 2, 't0', 's1', NoItemAtPosition::class];
        yield 'another track there' => [self::playlist(2, $items()), 0, 't1', 's1', ItemMismatch::class];
    }

    /** @param class-string<\Throwable> $refusal */
    #[Test]
    #[DataProvider('refusedMoves')]
    public function move_refused(Playlist $playlist, int $from, string $track, string $snapshot, string $refusal): void
    {
        $this->expectException($refusal);

        $playlist->assertCanMove(new Position($from), new Position(1), self::track($track), new SnapshotId($snapshot));
    }

    /**
     * The same cases as web/src/app/set/moving.spec.ts.
     *
     * @return iterable<string, array{int, int, list<string>}>
     */
    public static function moves(): iterable
    {
        yield 'up' => [3, 1, ['a', 'd', 'b', 'c', 'e']];
        yield 'down' => [1, 3, ['a', 'c', 'd', 'b', 'e']];
        yield 'to the first place' => [4, 0, ['e', 'a', 'b', 'c', 'd']];
        yield 'to the last place' => [0, 4, ['b', 'c', 'd', 'e', 'a']];
        yield 'one up' => [2, 1, ['a', 'c', 'b', 'd', 'e']];
        yield 'one down' => [2, 3, ['a', 'b', 'd', 'c', 'e']];
        yield 'to its own place' => [2, 2, ['a', 'b', 'c', 'd', 'e']];
    }

    /** @param list<string> $order */
    #[Test]
    #[DataProvider('moves')]
    public function moved_puts_the_item_at_its_new_place_and_the_ones_in_between_move_one(int $from, int $to, array $order): void
    {
        $items = array_map(static fn (int $n, string $track): PlaylistItem => new PlaylistItem(new Position($n), self::track($track),
            new \DateTimeImmutable('2026-11-20T20:00:0'.$n.'+00:00')), range(0, 4), ['a', 'b', 'c', 'd', 'e']);
        $playlist = self::playlist(5, $items);
        $addedAt = $items[$from]->addedAt();

        $playlist->moved(new Position($from), new Position($to), new SnapshotId('s2'));

        self::assertSame(array_map(null, range(0, 4), $order), self::positions($playlist));
        self::assertSame($items[$from], $playlist->items()[$to], 'the same item, so it keeps its row');
        self::assertSame($addedAt, $playlist->items()[$to]->addedAt());
        self::assertSame('s2', $playlist->snapshot()->value);
        self::assertSame(5, $playlist->trackCount());
    }

    #[Test]
    public function moved_takes_the_one_of_two_equal_tracks_at_the_position(): void
    {
        $items = [self::item(0, 't1'), self::item(1, 't2'), self::item(2, 't1')];
        $playlist = self::playlist(3, $items);

        $playlist->moved(new Position(2), new Position(0), new SnapshotId('s2'));

        self::assertSame([$items[2], $items[0], $items[1]], $playlist->items());
    }

    #[Test]
    public function moved_refuses_a_place_that_does_not_exist_and_changes_nothing(): void
    {
        $playlist = self::playlist(2, [self::item(0, 't0'), self::item(1, 't1')]);

        try {
            $playlist->moved(new Position(2), new Position(0), new SnapshotId('s2'));
            self::fail('accepted');
        } catch (NoItemAtPosition) {
        }
        try {
            $playlist->moved(new Position(0), new Position(2), new SnapshotId('s2'));
            self::fail('accepted');
        } catch (PositionOutOfRange) {
        }

        self::assertSame([[0, 't0'], [1, 't1']], self::positions($playlist));
        self::assertSame('s1', $playlist->snapshot()->value);
    }

    /** @return list<array{int, string}> */
    private static function positions(Playlist $playlist): array
    {
        return array_map(static fn (PlaylistItem $item): array => [$item->position()->value, $item->track()->externalId], $playlist->items());
    }

    private static function track(string $id): TrackReference
    {
        return new TrackReference(Source::Fake, $id);
    }

    private static function item(int $position, string $track): PlaylistItem
    {
        return new PlaylistItem(new Position($position), new TrackReference(Source::Fake, $track), null);
    }

    /** @param list<PlaylistItem> $items */
    private static function playlist(int $trackCount, array $items = [], bool $editable = true, bool $itemsKnown = true,
        bool $holdsOtherEntries = false): Playlist
    {
        return Playlist::fromSource(
            PlaylistId::fromString('019ab0c0-1111-7000-8000-000000000001'),
            UserId::fromString('019ab0c0-0000-7000-8000-000000000001'),
            new PlaylistReference(Source::Fake, 'flowing_2025'),
            'Flowing 2025',
            new SnapshotId('s1'),
            $editable,
            $itemsKnown,
            $trackCount,
            $items,
            $holdsOtherEntries,
        );
    }
}
