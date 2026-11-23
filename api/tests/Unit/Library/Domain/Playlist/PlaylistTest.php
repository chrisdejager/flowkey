<?php

declare(strict_types=1);

namespace App\Tests\Unit\Library\Domain\Playlist;

use App\Library\Domain\InvalidValue;
use App\Library\Domain\Playlist\Playlist;
use App\Library\Domain\Playlist\PlaylistItem;
use App\Library\Domain\PlaylistId;
use App\Library\Domain\PlaylistReference;
use App\Library\Domain\Position;
use App\Library\Domain\SnapshotId;
use App\Library\Domain\Source;
use App\Library\Domain\TrackReference;
use App\Library\Domain\UserId;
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

        $playlist = Playlist::fromSource($id, $user, $reference, 'Flowing 2025', new SnapshotId('s1'), true, false, 4, []);

        self::assertSame($id, $playlist->id());
        self::assertSame($user, $playlist->userId());
        self::assertSame($reference, $playlist->reference());
        self::assertSame('Flowing 2025', $playlist->name());
        self::assertSame('s1', $playlist->snapshot()->value);
        self::assertTrue($playlist->isEditable());
        self::assertFalse($playlist->itemsKnown());
        self::assertSame(4, $playlist->trackCount());
        self::assertSame(0, $playlist->version(), 'Doctrine sets the version on the first save');
        self::assertSame([], $playlist->items());
    }

    #[Test]
    public function replaced_by_source_takes_over_everything_but_the_identity(): void
    {
        $playlist = self::playlist(4);

        $items = [self::item(0, 't2'), self::item(1, 't1'), self::item(2, 't2')];
        $playlist->replacedBySource('Flowing 2025 (final)', new SnapshotId('s2'), false, true, 3, $items);

        self::assertSame('Flowing 2025 (final)', $playlist->name());
        self::assertSame('s2', $playlist->snapshot()->value);
        self::assertFalse($playlist->isEditable());
        self::assertTrue($playlist->itemsKnown());
        self::assertSame(3, $playlist->trackCount());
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
            $playlist->replacedBySource('Other', new SnapshotId('s2'), false, true, -1, []);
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
    public function an_item_knows_its_track_and_when_she_added_it(): void
    {
        $item = new PlaylistItem(new Position(3), new TrackReference(Source::Fake, 't1'), new \DateTimeImmutable('2026-11-20T20:24:31+00:00'));

        self::assertSame(3, $item->position()->value);
        self::assertEquals(new TrackReference(Source::Fake, 't1'), $item->track());
        self::assertEquals(new \DateTimeImmutable('2026-11-20T20:24:31+00:00'), $item->addedAt());
        self::assertNull($item->id);
        self::assertNull($item->playlist);
    }

    /** @return iterable<string, array{list<PlaylistItem>, bool, string}> */
    public static function illegalItems(): iterable
    {
        yield 'not from 0' => [[self::item(1, 't1')], true, 'Items are numbered 0, 1, 2, … in order; item 0 has position 1.'];
        yield 'a gap' => [[self::item(0, 't1'), self::item(2, 't2')], true, 'Items are numbered 0, 1, 2, … in order; item 1 has position 2.'];
        yield 'another source' => [[self::item(0, 't1'), new PlaylistItem(new Position(1), new TrackReference(Source::Spotify, 't2'), null)], true,
            'A fake playlist only holds fake tracks, got one from spotify.'];
        yield 'items not known' => [[self::item(0, 't1')], false, 'A playlist whose items are not known has no items.'];
    }

    /** @param list<PlaylistItem> $items */
    #[Test]
    #[DataProvider('illegalItems')]
    public function refuses_items_out_of_order_or_from_another_source_and_changes_nothing(array $items, bool $itemsKnown, string $message): void
    {
        $playlist = self::playlist(1, [self::item(0, 't0')]);
        try {
            $playlist->replacedBySource('Other', new SnapshotId('s2'), true, $itemsKnown, 2, $items);
            self::fail('accepted');
        } catch (InvalidValue $e) {
            self::assertSame($message, $e->getMessage());
        }
        self::assertSame('t0', $playlist->items()[0]->track()->externalId);
        self::assertCount(1, $playlist->items());
        self::assertNull($items[0]->playlist, 'a refused item is not taken');

        $this->expectExceptionMessage($message);
        Playlist::fromSource(PlaylistId::fromString('019ab0c0-1111-7000-8000-000000000001'), UserId::fromString('019ab0c0-0000-7000-8000-000000000001'),
            new PlaylistReference(Source::Fake, 'x'), 'X', new SnapshotId('s1'), true, $itemsKnown, 2, $items);
    }

    private static function item(int $position, string $track): PlaylistItem
    {
        return new PlaylistItem(new Position($position), new TrackReference(Source::Fake, $track), null);
    }

    /** @param list<PlaylistItem> $items */
    private static function playlist(int $trackCount, array $items = []): Playlist
    {
        return Playlist::fromSource(
            PlaylistId::fromString('019ab0c0-1111-7000-8000-000000000001'),
            UserId::fromString('019ab0c0-0000-7000-8000-000000000001'),
            new PlaylistReference(Source::Fake, 'flowing_2025'),
            'Flowing 2025',
            new SnapshotId('s1'),
            true,
            true,
            $trackCount,
            $items,
        );
    }
}
