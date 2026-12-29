<?php

declare(strict_types=1);

namespace App\AudioSources;

use App\Library\Application\Port\AudioFeatureProvider;
use App\Library\Application\Port\FoundFeatures;
use App\Library\Application\Port\LookupAnswer;
use App\Library\Application\Port\RecordingLookup;
use App\Library\Domain\RecordingId;

/**
 * The one lookup flow for every key/BPM source (Chris, phase 3 Gate 1): the enabled sources in order (AudioSources),
 * each asked only for the recordings it can take that still lack a key or a BPM, in its own batches. What a later
 * source finds fills in what an earlier one did not, never over it, each value with its own origin. A recording is not
 * found only when every source that could take it said no, or none could (one-way door 13): its origin then names
 * those sources, or `none`. A source that calls a recording found with neither key nor BPM said no.
 */
final readonly class AudioFeatureChain implements AudioFeatureProvider
{
    /** The origin of a recording that no enabled source can take. */
    public const string NO_SOURCE = 'none';

    /** @param non-empty-list<AudioSource> $sources in order */
    public function __construct(private array $sources)
    {
    }

    public function lookup(array $recordings): LookupAnswer
    {
        /** @var array<string, FoundFeatures> $found */
        $found = [];
        /** @var array<string, list<string>> $saidNo the names of the sources that said no, by recording id */
        $saidNo = [];
        foreach ($this->sources as $source) {
            $settings = $source->settings();
            $asked = array_values(array_filter($recordings, static fn (RecordingLookup $recording): bool => $settings->takes($recording)
                && !($found[$recording->recording->toString()] ?? null)?->complete()));
            /** @var int<1, max> $size checked by SourceSettings */
            $size = $settings->batchSize;
            foreach (array_chunk($asked, $size) as $batch) {
                $this->ask($source, $batch, $found, $saidNo);
            }
        }

        $notFound = [];
        foreach ($recordings as $recording) {
            $id = $recording->recording->toString();
            if (!isset($found[$id])) {
                $notFound[$id] = implode(',', $saidNo[$id] ?? [self::NO_SOURCE]);
            }
        }

        return new LookupAnswer($found, $notFound);
    }

    /**
     * @param list<RecordingLookup>        $batch
     * @param array<string, FoundFeatures> $found  what the sources found so far, by recording id
     * @param array<string, list<string>>  $saidNo
     */
    private function ask(AudioSource $source, array $batch, array &$found, array &$saidNo): void
    {
        $answer = $source->lookup($batch);
        $no = array_flip(array_map(static fn (RecordingId $id): string => $id->toString(), $answer->notFound));
        foreach ($batch as $recording) {
            $id = $recording->recording->toString();
            if (isset($answer->found[$id]) && !$answer->found[$id]->isEmpty()) {
                $found[$id] = isset($found[$id])
                    ? $found[$id]->withMissingFrom($answer->found[$id], $source->name())
                    : FoundFeatures::from($answer->found[$id], $source->name());
            } elseif (isset($no[$id]) || isset($answer->found[$id])) {
                $saidNo[$id][] = $source->name();
            } else {
                throw new \LogicException(\sprintf('The key/BPM source %s left recording %s unanswered.', $source->name(), $id));
            }
        }
    }
}
