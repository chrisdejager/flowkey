<?php

declare(strict_types=1);

namespace App\Library\Application\Sync;

use App\Library\Application\Port\AudioFeatureProvider;
use App\Shared\Domain\UserId;

/**
 * Asks the provider for the key and BPM of every recording that has none yet, in batches, Liked songs first. The
 * answer is stored also when nothing was found, so a recording is never asked twice (architecture, one-way door 4).
 * Without a provider (Spotify in phase 2) nothing is asked and nothing stored: an empty answer would mark her whole
 * library "not found" before a provider exists.
 */
final readonly class AudioFeatureFill
{
    private const int BATCHES_PER_PAGE = 20;

    public function __construct(private ?AudioFeatureProvider $provider, private AudioFeatureStore $store, private int $batchSize)
    {
        if ($batchSize < 1) {
            throw new \InvalidArgumentException(\sprintf('A batch holds at least one recording, got %d.', $batchSize));
        }
    }

    /** @return int how many recordings were looked up */
    public function fillMissing(UserId $user): int
    {
        if (null === $this->provider) {
            return 0;
        }
        /** @var int<1, max> $size checked in the constructor */
        $size = $this->batchSize;
        $lookedUp = 0;
        // Finding what is missing scans her whole pool: ask for many batches at a time, not one.
        while ([] !== ($page = $this->store->missing($user, $size * self::BATCHES_PER_PAGE))) {
            foreach (array_chunk($page, $size) as $batch) {
                $this->store->save($this->provider->name(), $batch, $this->provider->lookup($batch));
                $lookedUp += \count($batch);
            }
        }

        return $lookedUp;
    }
}
