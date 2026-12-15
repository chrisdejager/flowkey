<?php

declare(strict_types=1);

namespace App\Library\Application\Command;

use App\Library\Application\Sync\Transaction;
use App\Library\Domain\LibraryRead\LibraryRead;
use App\Library\Domain\LibraryRead\LibraryReadRepository;
use App\Library\Domain\LibraryRead\ReadTrigger;
use App\Shared\Application\CommandBus;
use App\Shared\Domain\UserId;
use Psr\Clock\ClockInterface;

final readonly class QueueLibraryReadHandler
{
    public function __construct(
        private LibraryReadRepository $reads,
        private CommandBus $bus,
        private Transaction $transaction,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(QueueLibraryRead $command): void
    {
        $user = UserId::fromString($command->userId);
        $trigger = ReadTrigger::from($command->trigger);
        if (ReadTrigger::FirstLogin === $trigger && $this->reads->hasFinishedOnce($user)) {
            return;
        }

        // The run and its message (an insert into messenger_messages) commit together: never a run without a worker
        // step, never a step without its run.
        $this->transaction->run(function () use ($user, $trigger): void {
            $read = LibraryRead::queued($this->reads->nextId(), $user, $trigger, $this->clock->now());
            if ($this->reads->add($read)) {
                $this->bus->dispatch(new ReadLibrary($read->id()->toString()));
            }
        });
    }
}
