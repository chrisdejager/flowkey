<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Shared\Application\CommandBus;

/** A command bus for unit tests: it handles nothing and keeps what was sent, with the delay of each. */
final class RecordingCommandBus implements CommandBus
{
    /** @var list<array{object, int}> */
    public array $sent = [];

    public function dispatch(object $command): void
    {
        $this->sent[] = [$command, 0];
    }

    public function dispatchAfter(object $command, int $seconds): void
    {
        $this->sent[] = [$command, $seconds];
    }
}
