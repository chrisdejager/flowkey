<?php

declare(strict_types=1);

namespace App\Library\Application\Command;

use App\Library\Application\Port\AudioFeatureProvider;
use App\Library\Application\Port\AudioSourceUnavailable;
use App\Library\Application\Port\RecordingLookup;
use App\Library\Application\Sync\AudioFeatureStore;
use App\Library\Domain\AudioLookup\AudioLookupRepository;
use App\Library\Domain\AudioLookup\LookupState;
use App\Library\Domain\AudioLookup\LookupWaitReason;
use App\Shared\Application\CommandBus;
use App\Shared\Application\Transaction;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;

/**
 * One step of the key/BPM lookup, in the worker: the next batch of recordings without a key/BPM status (a liked one
 * first) goes to the provider, its answer is stored and the next step queued, in one transaction, so exactly one step
 * is on its way while the lookup runs. With nothing missing the lookup is idle again, decided under its lock, so a read
 * that finishes meanwhile either sees it running (and this step sees that read's recordings) or queues it anew. A
 * step that comes while the lookup is idle is left over (a redelivery after the step that ended it) and does nothing;
 * a second chain of steps, should one start that way, ends with the first.
 *
 * When a key/BPM source is busy or down (LookupAnswer::$stopped), what was answered so far is stored and the lookup
 * waits until the moment the source named, its next step queued for then (CommandBus::dispatchAfter), in one transaction:
 * the worker is free meanwhile, a deploy loses nothing, and the lookup goes on by itself. A step that comes before that
 * moment (handed out again after its worker died) ends quietly, as the delayed one is on its way.
 *
 * When anything in a step fails (finding the batch, asking, storing: a source answering against its contract, or the
 * database going away), the lookup is idle again, so the next read queues it,
 * and the error goes on to Messenger, which does not retry it: otherwise it would stay queued or running with no step
 * on its way, and no read could queue it again.
 */
final readonly class LookUpAudioFeaturesHandler
{
    public function __construct(
        private AudioLookupRepository $lookups,
        private AudioFeatureStore $store,
        private ?AudioFeatureProvider $provider,
        private CommandBus $bus,
        private Transaction $transaction,
        private ClockInterface $clock,
        private LoggerInterface $logger,
        private int $batchSize = 20,
    ) {
    }

    public function __invoke(LookUpAudioFeatures $message): void
    {
        $started = $this->milliseconds();
        try {
            $batch = $this->nextBatch();
            if (null === $batch) {
                return;
            }
            if (null === $this->provider || [] === $batch) {
                $this->logger->info('audio_lookup.done');

                return;
            }
            $answer = $this->provider->lookup($batch);
            $this->transaction->run(function () use ($answer): void {
                $this->store->save($answer, $this->clock->now());
                if (null === $answer->stopped) {
                    $this->bus->dispatch(new LookUpAudioFeatures());
                } else {
                    $this->waitFor($answer->stopped);
                }
            });
        } catch (\Throwable $failed) {
            $this->transaction->run(function (): void {
                $lookup = $this->lookups->get();
                $lookup->done($this->clock->now());
                $this->lookups->save($lookup);
            });

            throw $failed;
        }
        $this->logger->info('audio_lookup.step', [
            'batch' => \count($batch),
            'found' => \count($answer->found),
            'not_found' => \count($answer->notFound),
            'ms' => $this->milliseconds() - $started,
        ]);
    }

    /**
     * Under the lookup's lock: the recordings this step looks up, the lookup running; none, the lookup idle (without a
     * provider nothing is ever asked: one-way door 10); null when this step has nothing to do: the lookup was idle
     * already, or waits still.
     *
     * @return list<RecordingLookup>|null
     */
    private function nextBatch(): ?array
    {
        return $this->transaction->run(function (): ?array {
            $lookup = $this->lookups->get();
            if (LookupState::Idle === $lookup->state()) {
                $this->logger->info('audio_lookup.left_over_step');

                return null;
            }
            $now = $this->clock->now();
            if ($lookup->waitsStill($now)) {
                $this->logger->info('audio_lookup.early_step', ['resumes_at' => $lookup->resumesAt()->format(\DATE_ATOM)]);

                return null;
            }
            $batch = null === $this->provider ? [] : $this->store->missing($this->batchSize);
            if ([] === $batch) {
                $lookup->done($now);
            } else {
                $lookup->started($now);
            }
            $this->lookups->save($lookup);

            return $batch;
        });
    }

    /** The lookup waits for the source and its next step is queued for then, no sooner: a step before that ends early. */
    private function waitFor(AudioSourceUnavailable $source): void
    {
        $now = $this->clock->now();
        $reason = $source->busy ? LookupWaitReason::SourceBusy : LookupWaitReason::SourceDown;
        $lookup = $this->lookups->get();
        $lookup->waitUntil($source->retryAt, $reason, $now);
        $resumesAt = $lookup->resumesAt();
        $this->lookups->save($lookup);
        // Both in whole seconds: resumes_at rounded up, now rounded down.
        $this->bus->dispatchAfter(new LookUpAudioFeatures(), $resumesAt->getTimestamp() - $now->getTimestamp());
        $this->logger->warning('audio_lookup.waiting', ['source' => $source->source, 'reason' => $reason->value, 'resumes_at' => $resumesAt->format(\DATE_ATOM)]);
    }

    private function milliseconds(): int
    {
        return (int) $this->clock->now()->format('Uv');
    }
}
