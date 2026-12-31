<?php

declare(strict_types=1);

namespace App\Library\Application\Query;

/** The sidebar's index status (GET /api/index): the DJ's tracks, and how many of them have a key and BPM. */
final readonly class IndexStatusView
{
    public function __construct(public int $tracks, public int $withKeyAndBpm)
    {
    }
}
