<?php

declare(strict_types=1);

namespace App\Library\Application\Port;

use App\Library\Domain\PlaylistReference;
use App\Library\Domain\SnapshotId;

/** A playlist as a MusicSource lists it, before it is indexed. */
final readonly class SourcePlaylist
{
    public function __construct(
        public PlaylistReference $reference,
        public string $name,
        public SnapshotId $snapshot,
        public bool $editable,
        public bool $itemsKnown,
        public int $trackCount,
    ) {
    }
}
