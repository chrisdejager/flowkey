<?php

declare(strict_types=1);

namespace App\Library\Domain\Playlist;

use App\Library\Domain\InvalidValue;
use App\Library\Domain\PlaylistId;
use App\Library\Domain\PlaylistReference;
use App\Library\Domain\SnapshotId;
use App\Library\Domain\UserId;

/**
 * One of the DJ's playlists in a source, as indexed. The source is leading: the index takes over its name, snapshot
 * and editable flag on every sync (replacedBySource). Its items follow in slice 2.
 */
final class Playlist
{
    /**
     * Doctrine's optimistic lock (Mapping/Playlist.Playlist.orm.xml); no domain method touches it. 0 until the first
     * save, which takes the column's default, 1.
     */
    private int $version = 0;

    private function __construct(
        private readonly PlaylistId $id,
        private readonly UserId $userId,
        private readonly PlaylistReference $reference,
        private string $name,
        private SnapshotId $snapshot,
        private bool $editable,
        private bool $itemsKnown,
        private int $trackCount,
    ) {
        self::assertTrackCount($trackCount);
    }

    /**
     * @param bool $editable   she owns it or collaborates on it, so Flowkey may insert and remove
     * @param bool $itemsKnown false when the source does not hand out the items (followed playlists)
     */
    public static function fromSource(PlaylistId $id, UserId $user, PlaylistReference $reference, string $name,
        SnapshotId $snapshot, bool $editable, bool $itemsKnown, int $trackCount): self
    {
        return new self($id, $user, $reference, $name, $snapshot, $editable, $itemsKnown, $trackCount);
    }

    public function replacedBySource(string $name, SnapshotId $snapshot, bool $editable, bool $itemsKnown, int $trackCount): void
    {
        self::assertTrackCount($trackCount);
        $this->name = $name;
        $this->snapshot = $snapshot;
        $this->editable = $editable;
        $this->itemsKnown = $itemsKnown;
        $this->trackCount = $trackCount;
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

    /** 0 until the first save; every save that changes the playlist increments it. */
    public function version(): int
    {
        return $this->version;
    }

    private static function assertTrackCount(int $trackCount): void
    {
        if ($trackCount < 0) {
            throw new InvalidValue(\sprintf('A track count cannot be negative, got %d.', $trackCount));
        }
    }
}
