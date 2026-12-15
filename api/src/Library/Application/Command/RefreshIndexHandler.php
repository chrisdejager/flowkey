<?php

declare(strict_types=1);

namespace App\Library\Application\Command;

use App\Library\Application\Port\CurrentUser;
use App\Library\Domain\LibraryRead\ReadTrigger;
use App\Shared\Application\CommandBus;

final readonly class RefreshIndexHandler
{
    public function __construct(private CurrentUser $user, private CommandBus $bus)
    {
    }

    public function __invoke(RefreshIndex $command): void
    {
        $this->bus->dispatch(new QueueLibraryRead($this->user->id()->toString(), ReadTrigger::Refresh->value));
    }
}
