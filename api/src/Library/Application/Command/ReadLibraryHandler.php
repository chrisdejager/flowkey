<?php

declare(strict_types=1);

namespace App\Library\Application\Command;

use App\Library\Application\Sync\LibraryReadListing;
use App\Library\Application\Sync\PlaylistIndexSync;
use App\Library\Domain\LibraryRead\LibraryRead;
use App\Library\Domain\LibraryRead\LibraryReadId;
use App\Library\Domain\LibraryRead\LibraryReadRepository;
use App\Library\Domain\LibraryRead\UnknownLibraryRead;
use App\Library\Domain\LibraryRead\WaitReason;
use App\Shared\Application\ActingUser;
use App\Shared\Application\CommandBus;
use App\Shared\Application\LoginNoLongerAccepted;
use App\Shared\Application\ReadBudgetUsed;
use App\Shared\Application\SourceBusy;
use App\Shared\Application\Transaction;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;

/**
 * One step of a read of the run's user's library: lists her playlists, or reads the playlists listed, for about
 * $stepSeconds (PlaylistIndexSync::readStep, which keeps the listing and writes the progress as it goes: a waiting read
 * goes on listing at the offset it got to), then queues the next step, or marks the read done once her playlists and Liked
 * songs are all read. Short steps keep a deploy's wait short: the worker stops between two steps, and a step cut off
 * is handed to the next worker (redeliver_timeout) and goes on where the index stopped.
 *
 * A source that asks Flowkey to wait longer than a step waits itself (SourceBusy over
 * PlaylistIndexSync::MAX_WAIT_SECONDS: Spotify's Retry-After) pauses the read: it waits until the moment the source
 * named (or its seconds from now, when it named no moment), and its next step is queued for then
 * (CommandBus::dispatchAfter), so the worker is free meanwhile and a deploy loses nothing; the step ends quietly. The
 * step queued for then runs the read again (LibraryRead::started); a step that comes before that moment (handed out
 * again after its worker died) ends quietly with an info line, as the delayed step is on its way.
 *
 * A step acts for her as a library read (ActingUser::actAsLibraryRead), so its calls count against the reads' daily
 * ceiling: at the ceiling a call is not sent (ReadBudgetUsed) and the read waits in the same way, until enough calls
 * have left the 24-hour window, with the reason `budget`; a full budget never fails a read, also when its short waits
 * in the step did not see room (her own calls may take it first).
 *
 * Any other failing step marks the read failed (source_busy when the source stayed busy, else source_error) and goes
 * on to Messenger, which logs it and does not retry (max_retries 0): "Refresh" queues a new read, and the sync skips
 * what is current. A source that no longer accepts her login (LoginNoLongerAccepted) marks it failed with login_required
 * and ends the step quietly: nothing in the worker went wrong, and her next login queues a new read
 * (QueueLibraryReadHandler). Any other NotLoggedIn (nobody acting) is a programming error and fails as above. A step
 * for a finished read (a redelivery) does nothing; a read that is finished while its step runs (a request took it over
 * as stalled) lets the step end quietly. A step for a read that is gone (the purge of a fake user's data deleted it
 * while the step was queued) ends quietly with an info line. CommandLoggingMiddleware logs every step's duration.
 */
final readonly class ReadLibraryHandler
{
    public function __construct(
        private LibraryReadRepository $reads,
        private PlaylistIndexSync $sync,
        private LibraryReadListing $listing,
        private ActingUser $acting,
        private CommandBus $bus,
        private Transaction $transaction,
        private ClockInterface $clock,
        private LoggerInterface $logger,
        private int $stepSeconds = 60,
    ) {
    }

    public function __invoke(ReadLibrary $message): void
    {
        $id = LibraryReadId::fromString($message->readId);
        try {
            $read = $this->reads->get($id);
        } catch (UnknownLibraryRead) {
            $this->logger->info('library_read.gone', ['read' => $id->toString()]);

            return;
        }
        if ($read->isFinished()) {
            return;
        }
        $context = ['read' => $id->toString(), 'user' => $read->userId()->toString()];
        if ($read->waitsStill($this->clock->now())) {
            // Handed out again (its worker died after the pause committed, before the ack): the delayed step is queued.
            $this->logger->info('library_read.early_step', $context + ['resumes_at' => $read->resumesAt()?->format(\DATE_ATOM)]);

            return;
        }
        $this->acting->actAsLibraryRead($read->userId());

        try {
            $read->started($this->clock->now());
            $this->reads->save($read);
            $until = $this->clock->now()->modify(\sprintf('+%d seconds', $this->stepSeconds));
            $finished = $this->sync->readStep($read->userId(), new LibraryReadProgress($this->reads, $this->listing, $this->transaction, $id, $this->clock), $until);
            $this->endStep($id, $finished, $context);
        } catch (\Throwable $failure) {
            $this->fail($id, $failure, $context);
        } finally {
            $this->acting->forget();
        }
    }

    /** @param array{read: string, user: string} $context */
    private function endStep(LibraryReadId $id, bool $finished, array $context): void
    {
        // Loaded again: the sync clears the unit of work after every playlist, so the instance above is stale.
        $read = $this->reads->get($id);
        if (!$finished) {
            $this->bus->dispatch(new ReadLibrary($id->toString()));
            $this->logger->info('library_read.step', $context + [
                'playlists_done' => $read->playlistsDone(),
                'playlists_total' => $read->playlistsTotal(),
                'liked_songs' => $read->likedSongsDone(),
            ]);

            return;
        }
        $read->done($this->clock->now());
        $this->reads->save($read);
        $startedAt = $read->startedAt() ?? $read->queuedAt();
        $this->logger->info('library_read.done', $context + [
            'trigger' => $read->trigger()->value,
            'playlists' => $read->playlistsTotal(),
            'seconds' => $this->clock->now()->getTimestamp() - $startedAt->getTimestamp(),
        ]);
    }

    /** @param array{read: string, user: string} $context */
    private function fail(LibraryReadId $id, \Throwable $failure, array $context): void
    {
        $read = $this->reads->get($id);
        if ($read->isFinished()) {
            $this->logger->info('library_read.taken_over', $context);

            return;
        }
        if ($failure instanceof ReadBudgetUsed || ($failure instanceof SourceBusy && $failure->retryAfterSeconds > PlaylistIndexSync::MAX_WAIT_SECONDS)) {
            $this->wait($read, $failure, $context);

            return;
        }
        if ($failure instanceof LoginNoLongerAccepted) {
            $read->failed(LibraryRead::LOGIN_REQUIRED, $this->clock->now());
            $this->reads->save($read);
            $this->logger->warning('library_read.login_required', $context + ['trigger' => $read->trigger()->value]);

            return;
        }
        $read->failed($failure instanceof SourceBusy ? 'source_busy' : 'source_error', $this->clock->now());
        $this->reads->save($read);
        $this->logger->error('library_read.failed', $context + ['trigger' => $read->trigger()->value, 'exception' => $failure::class]);

        throw $failure;
    }

    /**
     * Pauses the read until the source may answer again; the pause and its next step commit together, so a waiting read
     * always has its step on the way.
     *
     * @param array{read: string, user: string} $context
     */
    private function wait(LibraryRead $read, SourceBusy $busy, array $context): void
    {
        $now = $this->clock->now();
        $resumesAt = $busy->retryAt ?? self::wholeSecondAfter($now, $busy->retryAfterSeconds);
        $reason = $busy instanceof ReadBudgetUsed ? WaitReason::Budget : WaitReason::SourceBusy;
        $this->transaction->run(function () use ($read, $resumesAt, $reason, $now): void {
            $read->waitUntil($resumesAt, $reason, $now);
            $this->reads->save($read);
            $this->bus->dispatchAfter(new ReadLibrary($read->id()->toString()),
                (int) ceil((float) $resumesAt->format('U.u') - (float) $now->format('U.u')));
        });
        $this->logger->warning('library_read.waiting', $context + ['resumes_at' => $resumesAt->format(\DATE_ATOM), 'reason' => $reason->value]);
    }

    /** $seconds after $now, rounded up to a whole second, as the moments a source names are. */
    private static function wholeSecondAfter(\DateTimeImmutable $now, int $seconds): \DateTimeImmutable
    {
        return new \DateTimeImmutable('@'.((int) ceil((float) $now->format('U.u')) + $seconds))->setTimezone($now->getTimezone());
    }
}
