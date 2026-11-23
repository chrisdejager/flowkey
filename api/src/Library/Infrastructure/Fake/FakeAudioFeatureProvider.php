<?php

declare(strict_types=1);

namespace App\Library\Infrastructure\Fake;

use App\Library\Application\Port\AudioFeatureProvider;
use App\Library\Application\Port\AudioFeatures;
use App\Library\Domain\Bpm;
use App\Library\Domain\CamelotKey;
use App\Library\Domain\Source;

/**
 * The key/BPM provider of phase 1: it knows what the fake source's tracks say (the export's Key, Mode and Tempo).
 * A recording whose track has neither is not found, like a track a real provider does not know.
 */
final readonly class FakeAudioFeatureProvider implements AudioFeatureProvider
{
    public function __construct(private FakeSourceStore $store)
    {
    }

    public function name(): string
    {
        return 'fake';
    }

    public function lookup(array $recordings): array
    {
        $state = $this->store->load();
        $found = [];
        foreach ($recordings as $lookup) {
            if (Source::Fake !== $lookup->reference->source) {
                continue;
            }
            $track = $state->track($lookup->reference->externalId);
            if (null !== $track->key || null !== $track->bpm) {
                $found[$lookup->recording->toString()] = new AudioFeatures(
                    null === $track->key ? null : CamelotKey::fromString($track->key),
                    null === $track->bpm ? null : new Bpm($track->bpm),
                );
            }
        }

        return $found;
    }
}
