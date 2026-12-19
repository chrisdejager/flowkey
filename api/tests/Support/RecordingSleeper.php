<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Library\Application\Port\Sleeper;

/** Waits not at all, and keeps how long it was asked to wait. */
final class RecordingSleeper implements Sleeper
{
    /** @var list<int> */
    public array $slept = [];

    public function sleep(int $seconds): void
    {
        $this->slept[] = $seconds;
    }
}
