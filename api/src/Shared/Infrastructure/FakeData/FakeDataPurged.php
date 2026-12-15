<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\FakeData;

/** What one FakeDataPurge removed; all zero when there was nothing of the fake source left. */
final readonly class FakeDataPurged
{
    public function __construct(public int $users, public int $references, public int $recordings)
    {
    }
}
