<?php

declare(strict_types=1);

namespace App\Library\Application\Command;

use App\Library\Application\Sync\PlaylistIndexSync;
use App\Library\Domain\LibraryRead\LibraryReadId;
use App\Library\Domain\LibraryRead\LibraryReadRepository;
use App\Shared\Application\ActingUser;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;

/**
 * Reads the whole library of the run's user (sync 1) and marks the run done. Any failure marks it failed and goes on
 * to Messenger, which logs it and does not retry (max_retries 0): the next "Refresh" queues a new read, and the sync
 * skips what is current. A message for a finished run (a redelivery) does nothing. CommandLoggingMiddleware logs the
 * duration of every run.
 */
final readonly class ReadLibraryHandler
{
    public function __construct(
        private LibraryReadRepository $reads,
        private PlaylistIndexSync $sync,
        private ActingUser $acting,
        private ClockInterface $clock,
        private LoggerInterface $logger,
    ) {
    }

    public function __invoke(ReadLibrary $message): void
    {
        $id = LibraryReadId::fromString($message->readId);
        $read = $this->reads->get($id);
        if ($read->isFinished()) {
            return;
        }
        $context = ['read' => $id->toString(), 'user' => $read->userId()->toString(), 'trigger' => $read->trigger()->value];
        $this->acting->actAs($read->userId());

        try {
            $read->started($this->clock->now());
            $this->reads->save($read);
            $report = $this->sync->syncAll($read->userId());
        } catch (\Throwable $failure) {
            // Loaded again: the sync clears the unit of work after every playlist, so the instance above is stale.
            $read = $this->reads->get($id);
            $read->failed('source_error', $this->clock->now());
            $this->reads->save($read);
            $this->logger->error('library_read.failed', $context + ['exception' => $failure::class]);

            throw $failure;
        } finally {
            $this->acting->forget();
        }

        $read = $this->reads->get($id);
        $read->done($this->clock->now());
        $this->reads->save($read);
        $this->logger->info('library_read.done', $context + [
            'playlists' => $report->added + $report->changed + $report->unchanged,
            'changed' => $report->added + $report->changed,
            'liked_songs' => $report->likedSongs,
        ]);
    }
}
