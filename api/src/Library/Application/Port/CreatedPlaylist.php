<?php

declare(strict_types=1);

namespace App\Library\Application\Port;

use App\Library\Domain\PlaylistReference;
use App\Library\Domain\SnapshotId;

/** What the source answers when it made a playlist: how it knows it, and its first version. */
final readonly class CreatedPlaylist
{
    public function __construct(public PlaylistReference $reference, public SnapshotId $snapshot)
    {
    }
}
