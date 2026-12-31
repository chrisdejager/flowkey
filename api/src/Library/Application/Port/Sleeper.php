<?php

declare(strict_types=1);

namespace App\Library\Application\Port;

/** Waits: in a library read until a busy source may answer again (its Retry-After), before a change until the source shows the last one. A fake in tests. */
interface Sleeper
{
    public function sleep(int $seconds): void;
}
