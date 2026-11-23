<?php

declare(strict_types=1);

namespace App\Library\Application\Sync;

use App\Library\Application\Port\AudioFeatureProvider;
use App\Library\Domain\UserId;

/**
 * Asks the provider for the key and BPM of every recording that has none yet, in batches, Liked songs first. The
 * answer is stored also when nothing was found, so a recording is never asked twice (architecture, one-way door 4).
 */
final readonly class AudioFeatureFill
{
    public function __construct(private AudioFeatureProvider $provider, private AudioFeatureStore $store, private int $batchSize)
    {
        if ($batchSize < 1) {
            throw new \InvalidArgumentException(\sprintf('A batch holds at least one recording, got %d.', $batchSize));
        }
    }

    /** @return int how many recordings were looked up */
    public function fillMissing(UserId $user): int
    {
        $lookedUp = 0;
        while ([] !== ($batch = $this->store->missing($user, $this->batchSize))) {
            $this->store->save($this->provider->name(), $batch, $this->provider->lookup($batch));
            $lookedUp += \count($batch);
        }

        return $lookedUp;
    }
}
