<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Shared\Application\Transaction;

/** Runs the work at once, for unit tests without a database; counts the transactions a database would have run. */
final class InlineTransaction implements Transaction
{
    public int $runs = 0;
    public bool $open = false;

    public function run(\Closure $work): mixed
    {
        ++$this->runs;

        return $work();
    }

    public function isOpen(): bool
    {
        return $this->open;
    }
}
