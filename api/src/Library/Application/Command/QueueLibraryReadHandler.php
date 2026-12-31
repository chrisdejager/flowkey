<?php

declare(strict_types=1);

namespace App\Library\Application\Command;

use App\Shared\Application\Transaction;
use App\Library\Domain\LibraryRead\LibraryRead;
use App\Library\Domain\LibraryRead\LibraryReadRepository;
use App\Library\Domain\LibraryRead\ReadTrigger;
use App\Shared\Application\CommandBus;
use App\Shared\Domain\UserId;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;

/**
 * Queues a read of the DJ's library and its first step for the worker. A login (trigger first_login) reads only what
 * readAtLogin says; with nothing to read it is a no-op.
 *
 * While a read is queued, running or waiting it is a no-op too, except when that read has stalled
 * (LibraryRead::hasStalled: its worker died and its message is gone, or a waiting read's step never came). Such a read
 * is marked failed (stalled) and a new one queued in its place; the new read carries on where the index stopped. That holds for every read it queues, "Refresh" or a login's.
 */
final readonly class QueueLibraryReadHandler
{
    public function __construct(
        private LibraryReadRepository $reads,
        private CommandBus $bus,
        private Transaction $transaction,
        private ClockInterface $clock,
        private LoggerInterface $logger,
    ) {
    }

    public function __invoke(QueueLibraryRead $command): void
    {
        $user = UserId::fromString($command->userId);
        $trigger = ReadTrigger::from($command->trigger);
        if (ReadTrigger::FirstLogin === $trigger) {
            $trigger = $this->readAtLogin($user);
            if (null === $trigger) {
                return;
            }
        }

        // The run and its message (an insert into messenger_messages) commit together: never a run without a worker
        // step, never a step without its run.
        $this->transaction->run(function () use ($user, $trigger): void {
            $read = LibraryRead::queued($this->reads->nextId(), $user, $trigger, $this->clock->now());
            $added = $this->reads->add($read);
            if (!$added && $this->tookOverStalled($user)) {
                // Another request may have taken it over first; then its read is the one on its way.
                $added = $this->reads->add($read);
            }
            if ($added) {
                $this->bus->dispatch(new ReadLibrary($read->id()->toString()));
            }
        });
    }

    /**
     * What a login reads: the DJ's library until it has been read once; after that only a read the source stopped
     * because it no longer accepted the DJ's login, again with what started it (their "Refresh"), so it goes on where
     * the index stopped.
     */
    private function readAtLogin(UserId $user): ?ReadTrigger
    {
        if (!$this->reads->hasFinishedOnce($user)) {
            return ReadTrigger::FirstLogin;
        }
        $latest = $this->reads->latest($user);

        return true === $latest?->waitsForLogin() ? $latest->trigger() : null;
    }

    /** Whether the user's active read had stalled and is now failed, which makes room for a new one. */
    private function tookOverStalled(UserId $user): bool
    {
        $active = $this->reads->active($user);
        if (null === $active || !$active->hasStalled($this->clock->now())) {
            return false;
        }
        $lastMoved = $active->updatedAt();
        $active->failed('stalled', $this->clock->now());
        $this->reads->save($active);
        $this->logger->warning('library_read.taken_over', [
            'read' => $active->id()->toString(),
            'user' => $user->toString(),
            'updated_at' => $lastMoved->format(\DATE_ATOM), // when it last moved, before the take-over
        ]);

        return true;
    }
}
