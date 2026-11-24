<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared;

/** A command with primitives, as our commands are, for the bus tests. */
final readonly class SampleCommand
{
    public function __construct(public string $playlistId, public int $position)
    {
    }
}
