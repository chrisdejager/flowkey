<?php

declare(strict_types=1);

namespace App\Library\Infrastructure\Fake;

use App\AudioSources\AudioSource;
use App\AudioSources\LookupField;
use App\AudioSources\SourceAnswer;
use App\AudioSources\SourceSettings;
use App\Library\Application\Port\AudioFeatures;
use App\Library\Domain\Bpm;
use App\Library\Domain\CamelotKey;
use App\Library\Domain\Source;

/**
 * The key/BPM source of the fake music source (FLOWKEY_AUDIO_SOURCES=fake): it knows what the fake source's tracks
 * say (the export's Key, Mode and Tempo). A recording whose track has neither is not found, like a track a real source
 * does not know. It sits with the fake source, as it reads its state; the one place outside AudioSources that knows
 * AudioSources (DomainIsPlainPhpTest).
 */
final readonly class FakeAudioSource implements AudioSource
{
    /** As many as a step hands over: the fake answers at once. */
    private const int BATCH_SIZE = 50;

    public function __construct(private FakeSourceStore $store)
    {
    }

    public function name(): string
    {
        return 'fake';
    }

    public function settings(): SourceSettings
    {
        return new SourceSettings([LookupField::referenceIn(Source::Fake)], self::BATCH_SIZE);
    }

    public function lookup(array $recordings): SourceAnswer
    {
        $state = $this->store->load();
        $found = [];
        $notFound = [];
        foreach ($recordings as $lookup) {
            $track = $state->track($lookup->reference->externalId);
            if (null === $track->key && null === $track->bpm) {
                $notFound[] = $lookup->recording;
            } else {
                $found[$lookup->recording->toString()] = new AudioFeatures(
                    null === $track->key ? null : CamelotKey::fromString($track->key),
                    null === $track->bpm ? null : new Bpm($track->bpm),
                );
            }
        }

        return new SourceAnswer($found, $notFound);
    }
}
