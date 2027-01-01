<?php

declare(strict_types=1);

namespace App\Library\Application\Lookup;

use App\Library\Application\Command\LookUpAudioFeatures;
use App\Library\Application\Port\AudioFeatureProvider;
use App\Library\Domain\AudioLookup\AudioLookupRepository;
use App\Shared\Application\CommandBus;
use App\Shared\Application\Transaction;
use Psr\Clock\ClockInterface;

/**
 * Starts the key/BPM lookup after a read (PlaylistIndexSync): an idle lookup, or one that stalled, is queued and its first step sent to the
 * worker, in one transaction under the lookup's lock; a lookup on its way already takes the new recordings in its next
 * steps, so nothing is sent. Without a provider nothing is queued (one-way door 10).
 */
final readonly class AudioLookupQueue
{
    public function __construct(
        private AudioLookupRepository $lookups,
        private ?AudioFeatureProvider $provider,
        private CommandBus $bus,
        private Transaction $transaction,
        private ClockInterface $clock,
    ) {
    }

    public function queue(): void
    {
        if (null === $this->provider) {
            return;
        }
        $this->transaction->run(function (): void {
            $lookup = $this->lookups->get();
            if ($lookup->queue($this->clock->now())) {
                $this->lookups->save($lookup);
                $this->bus->dispatch(new LookUpAudioFeatures());
            }
        });
    }
}
