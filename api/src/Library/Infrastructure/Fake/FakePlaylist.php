<?php

declare(strict_types=1);

namespace App\Library\Infrastructure\Fake;

/** A playlist in the fake source's state: what Spotify would hold for it. */
final readonly class FakePlaylist
{
    /** @param list<FakeItem> $items in playlist order, duplicates kept */
    public function __construct(
        public string $id,
        public string $name,
        public bool $editable,
        public string $snapshot,
        public array $items,
    ) {
    }

    /**
     * The fake's snapshot rule: the first 16 hex characters of a SHA-256 over the track ids (and local files' names) in
     * order, so the same export always gives the same state and a changed playlist gets a new snapshot.
     *
     * @param list<FakeItem> $items
     */
    public static function snapshotOf(array $items): string
    {
        return substr(hash('sha256', implode("\n", array_map(static fn (FakeItem $item): string => $item->track, $items))), 0, 16);
    }

    /** This playlist with $item at $at (0 … the item count), the items from there on one down, and its new snapshot. */
    public function withInserted(int $at, FakeItem $item): self
    {
        $items = $this->items;
        array_splice($items, $at, 0, [$item]);

        return new self($this->id, $this->name, $this->editable, self::snapshotOf($items), $items);
    }

    /** This playlist without the item at $at (0 … count - 1), the items after it one up, and its new snapshot. */
    public function withoutItemAt(int $at): self
    {
        $items = $this->items;
        array_splice($items, $at, 1);

        return new self($this->id, $this->name, $this->editable, self::snapshotOf($items), $items);
    }

    /** This playlist with the item at $from at $to (both 0 … count - 1), the ones in between one place on, and its new snapshot. */
    public function withMoved(int $from, int $to): self
    {
        $items = $this->items;
        array_splice($items, $to, 0, array_splice($items, $from, 1));

        return new self($this->id, $this->name, $this->editable, self::snapshotOf($items), $items);
    }
}
