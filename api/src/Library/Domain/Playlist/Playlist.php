<?php

declare(strict_types=1);

namespace App\Library\Domain\Playlist;

use App\Library\Domain\InvalidValue;
use App\Library\Domain\PlaylistId;
use App\Library\Domain\PlaylistReference;
use App\Library\Domain\Position;
use App\Library\Domain\SnapshotId;
use App\Library\Domain\TrackReference;
use App\Shared\Domain\UserId;

/**
 * One of the DJ's playlists in a source, as indexed, with its items. The source is leading: the index takes over its
 * name, snapshot, editable flag and items on every sync (replacedBySource). A targeted change (insert, remove, move) is checked
 * here first, applied by the source, then recorded here with the source's new snapshot. A playlist the DJ makes in
 * Flowkey (createdEmpty) starts here right after the source made it.
 */
final class Playlist
{
    /**
     * Doctrine's optimistic lock (Mapping/Playlist.Playlist.orm.xml); no domain method touches it. 0 until the first
     * save, which takes the column's default, 1.
     */
    private int $version = 0;

    /**
     * A plain list in the domain; Doctrine swaps in its own collection when it saves or loads the playlist. So only
     * iterate it, append to it ([] works on both) or unset one item: replacing it in a targeted change would make
     * Doctrine delete every row. Not kept in order or without gaps after a change; items() sorts.
     *
     * @var array<int, PlaylistItem>|(\ArrayAccess<int|null, PlaylistItem>&\Traversable<int, PlaylistItem>)
     */
    private array|\ArrayAccess $items;

    /** @param list<PlaylistItem> $items */
    private function __construct(
        private readonly PlaylistId $id,
        private readonly UserId $userId,
        private readonly PlaylistReference $reference,
        private string $name,
        private SnapshotId $snapshot,
        private bool $editable,
        private bool $itemsKnown,
        private int $trackCount,
        array $items,
        private bool $holdsOtherEntries,
    ) {
        $this->items = $this->taken($itemsKnown, $trackCount, $items, $holdsOtherEntries);
    }

    /**
     * @param bool              $editable   the DJ owns it or collaborates on it, so Flowkey may change it
     * @param bool              $itemsKnown false when the source does not hand out the items (followed playlists)
     * @param int               $trackCount from the source, also when the items are not known
     * @param list<PlaylistItem> $items     at positions 0, 1, 2, … in that order, all of the playlist's own source
     * @param bool              $holdsOtherEntries the source holds entries that are no track of it (a local file, an
     *                                             episode), which $items leave out; only when the items are known
     */
    public static function fromSource(PlaylistId $id, UserId $user, PlaylistReference $reference, string $name,
        SnapshotId $snapshot, bool $editable, bool $itemsKnown, int $trackCount, array $items, bool $holdsOtherEntries): self
    {
        return new self($id, $user, $reference, $name, $snapshot, $editable, $itemsKnown, $trackCount, $items, $holdsOtherEntries);
    }

    /** The playlist the source just made for the DJ: theirs to change, without a track. */
    public static function createdEmpty(PlaylistId $id, UserId $user, PlaylistReference $reference, PlaylistName $name, SnapshotId $snapshot): self
    {
        return new self($id, $user, $reference, $name->value, $snapshot, true, true, 0, [], false);
    }

    /** @param list<PlaylistItem> $items as for fromSource; they replace the current items */
    public function replacedBySource(string $name, SnapshotId $snapshot, bool $editable, bool $itemsKnown, int $trackCount,
        array $items, bool $holdsOtherEntries): void
    {
        $this->items = $this->taken($itemsKnown, $trackCount, $items, $holdsOtherEntries);
        $this->name = $name;
        $this->snapshot = $snapshot;
        $this->editable = $editable;
        $this->itemsKnown = $itemsKnown;
        $this->trackCount = $trackCount;
        $this->holdsOtherEntries = $holdsOtherEntries;
    }

    /**
     * Guards only; the source applies the change.
     *
     * @throws PlaylistNotEditable       when the DJ may not change it, or its items are not known
     * @throws PlaylistHoldsOtherEntries when its positions in the source are not the index's
     * @throws PlaylistChanged           when the index holds another snapshot than the one the change was made for
     * @throws ForeignTrack|PositionOutOfRange
     */
    public function assertCanInsert(Position $at, TrackReference $track, SnapshotId $expected): void
    {
        $this->assertChangeable($expected);
        $this->assertPlaceable($at, $track);
    }

    /**
     * Guards only; the source applies the change.
     *
     * @throws PlaylistNotEditable       when the DJ may not change it, or its items are not known
     * @throws PlaylistHoldsOtherEntries when its positions in the source are not the index's
     * @throws PlaylistChanged           when the index holds another snapshot than the one the change was made for
     * @throws NoItemAtPosition|ItemMismatch
     */
    public function assertCanRemove(Position $at, TrackReference $track, SnapshotId $expected): void
    {
        $this->assertChangeable($expected);
        $found = $this->itemAt($at);
        if ($found->track()->source !== $track->source || $found->track()->externalId !== $track->externalId) {
            throw new ItemMismatch($this->id, $at, $found->track(), $track);
        }
    }

    /**
     * Guards only; the source applies the change.
     *
     * @throws PlaylistNotEditable       when the DJ may not change it, or its items are not known
     * @throws PlaylistHoldsOtherEntries when its positions in the source are not the index's
     * @throws PlaylistChanged           when the index holds another snapshot than the one the change was made for
     * @throws NoItemAtPosition|ItemMismatch
     * @throws PositionOutOfRange        when $to is past the last item
     */
    public function assertCanMove(Position $from, Position $to, TrackReference $track, SnapshotId $expected): void
    {
        $this->assertCanRemove($from, $track, $expected);
        $this->assertWithin($to, \count($this->items()) - 1);
    }

    /** The source inserted the track at $at (items from there on move one down) and handed out its new snapshot. */
    public function inserted(Position $at, TrackReference $track, \DateTimeImmutable $addedAt, SnapshotId $new): void
    {
        $this->assertPlaceable($at, $track);
        foreach ($this->items as $item) {
            if ($item->position()->value >= $at->value) {
                $item->movedTo(new Position($item->position()->value + 1));
            }
        }
        $item = new PlaylistItem($at, $track, $addedAt);
        $item->belongTo($this);
        $this->items[] = $item;
        $this->snapshot = $new;
        ++$this->trackCount;
    }

    /** The source removed the item at $at (the items after it move one up) and handed out its new snapshot. */
    public function removed(Position $at, SnapshotId $new): void
    {
        $removed = $this->itemAt($at);
        foreach ($this->items as $key => $item) {
            if ($item->position()->value < $at->value) {
                continue;
            }
            if ($item === $removed) {
                unset($this->items[$key]); // orphan removal deletes the row
            } else {
                $item->movedTo(new Position($item->position()->value - 1));
            }
        }
        $this->snapshot = $new;
        --$this->trackCount;
    }

    /**
     * The source moved the item at $from so that it is at $to now (those in between moved one place) and handed out its
     * new snapshot. The item keeps its added at.
     */
    public function moved(Position $from, Position $to, SnapshotId $new): void
    {
        $item = $this->itemAt($from);
        $order = $this->items();
        $this->assertWithin($to, \count($order) - 1);
        array_splice($order, $from->value, 1);
        array_splice($order, $to->value, 0, [$item]);
        foreach ($order as $position => $each) {
            $each->movedTo(new Position($position));
        }
        $this->snapshot = $new;
    }

    public function id(): PlaylistId
    {
        return $this->id;
    }

    public function userId(): UserId
    {
        return $this->userId;
    }

    public function reference(): PlaylistReference
    {
        return $this->reference;
    }

    public function name(): string
    {
        return $this->name;
    }

    public function snapshot(): SnapshotId
    {
        return $this->snapshot;
    }

    public function isEditable(): bool
    {
        return $this->editable;
    }

    public function itemsKnown(): bool
    {
        return $this->itemsKnown;
    }

    public function trackCount(): int
    {
        return $this->trackCount;
    }

    /**
     * The source holds entries that are no track of it (Spotify: a local file, an episode, a track it removed). The
     * index leaves them out, so behind the first of them its positions are lower than the source's, and a change by
     * position would hit another track there: such a playlist is not changed from Flowkey (2026-12-16).
     */
    public function holdsOtherEntries(): bool
    {
        return $this->holdsOtherEntries;
    }

    /** @return list<PlaylistItem> in position order */
    public function items(): array
    {
        $items = [];
        foreach ($this->items as $item) {
            $items[] = $item;
        }
        usort($items, static fn (PlaylistItem $a, PlaylistItem $b): int => $a->position()->value <=> $b->position()->value);

        return $items;
    }

    /** 0 until the first save; every save that changes the playlist increments it. */
    public function version(): int
    {
        return $this->version;
    }

    private function itemAt(Position $at): PlaylistItem
    {
        foreach ($this->items as $item) {
            if ($item->position()->value === $at->value) {
                return $item;
            }
        }

        throw new NoItemAtPosition($this->id, $at);
    }

    /** @throws PlaylistNotEditable|PlaylistHoldsOtherEntries|PlaylistChanged */
    private function assertChangeable(SnapshotId $expected): void
    {
        if (!$this->editable || !$this->itemsKnown) {
            throw new PlaylistNotEditable($this->id);
        }
        if ($this->holdsOtherEntries) {
            throw new PlaylistHoldsOtherEntries($this->id);
        }
        if (!$this->snapshot->equals($expected)) {
            throw PlaylistChanged::sinceShown($this->id, $this->snapshot, $expected);
        }
    }

    private function assertPlaceable(Position $at, TrackReference $track): void
    {
        if ($track->source !== $this->reference->source) {
            throw new ForeignTrack($this->reference->source, $track->source);
        }
        $this->assertWithin($at, \count($this->items()));
    }

    private function assertWithin(Position $at, int $last): void
    {
        if ($at->value > $last) {
            throw new PositionOutOfRange($this->id, \count($this->items()), $last, $at);
        }
    }

    /**
     * Checks the items before anything changes, then makes them this playlist's.
     *
     * @param list<PlaylistItem> $items
     *
     * @return list<PlaylistItem>
     */
    private function taken(bool $itemsKnown, int $trackCount, array $items, bool $holdsOtherEntries): array
    {
        if ($trackCount < 0) {
            throw new InvalidValue(\sprintf('A track count cannot be negative, got %d.', $trackCount));
        }
        if (!$itemsKnown && ([] !== $items || $holdsOtherEntries)) {
            throw new InvalidValue('A playlist whose items are not known has no items and no other entries.');
        }
        foreach ($items as $index => $item) {
            if ($item->position()->value !== $index) {
                throw new InvalidValue(\sprintf('Items are numbered 0, 1, 2, … in order; item %d has position %d.', $index, $item->position()->value));
            }
            if ($item->track()->source !== $this->reference->source) {
                throw new InvalidValue(\sprintf('A %s playlist only holds %s tracks, got one from %s.', $this->reference->source->value,
                    $this->reference->source->value, $item->track()->source->value));
            }
        }
        foreach ($items as $item) {
            $item->belongTo($this);
        }

        return $items;
    }
}
