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
 * those sources, or `none`. A source that calls a recording found with neither key nor BPM said no. A source that
 * stops part-way (busy or down) leaves the recordings it did not answer out of the whole answer, asked of no later
 * source either; what it did answer still goes on to the next. The first source that stopped says until when.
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
        $stopped = null;
        foreach ($this->sources as $source) {
            $settings = $source->settings();
            $asked = array_filter($recordings, static fn (RecordingLookup $recording): bool => $settings->takes($recording)
                && !($found[$recording->recording->toString()] ?? null)?->complete());
            $answer = self::ask($source, $asked);
            $stopped ??= $answer->stopped;
            $unanswered = self::merge($source->name(), $asked, $answer, $found, $saidNo);
            // Left for a later step whole: also what an earlier source found, as a stored value is never completed.
            $recordings = array_filter($recordings, static fn (RecordingLookup $recording): bool => !isset($unanswered[$recording->recording->toString()]));
            $found = array_diff_key($found, $unanswered);
        }

        $notFound = [];
        foreach ($recordings as $recording) {
            $id = $recording->recording->toString();
            if (!isset($found[$id])) {
                $notFound[$id] = implode(',', $saidNo[$id] ?? [self::NO_SOURCE]);
            }
        }

        return new LookupAnswer($found, $notFound, $stopped);
    }

    /**
     * The source's answer to all of them, asked in its own batches until it stops.
     *
     * @param array<RecordingLookup> $asked
     */
    private static function ask(AudioSource $source, array $asked): SourceAnswer
    {
        $found = [];
        $notFound = [];
        /** @var int<1, max> $size checked by SourceSettings */
        $size = $source->settings()->batchSize;
        foreach (array_chunk($asked, $size) as $batch) {
            $answer = $source->lookup($batch);
            $found += $answer->found;
            $notFound = [...$notFound, ...$answer->notFound];
            if (null !== $answer->stopped) {
                return new SourceAnswer($found, $notFound, $answer->stopped);
            }
        }

        return new SourceAnswer($found, $notFound);
    }

    /**
     * Adds a source's answer to what the sources before it said.
     *
     * @param array<RecordingLookup>       $asked
     * @param array<string, FoundFeatures> $found  what the sources found so far, by recording id
     * @param array<string, list<string>>  $saidNo
     *
     * @return array<string, RecordingLookup> the recordings it did not come to, as it stopped, by id
     */
    private static function merge(string $name, array $asked, SourceAnswer $answer, array &$found, array &$saidNo): array
    {
        $unanswered = [];
        $no = array_flip(array_map(static fn (RecordingId $id): string => $id->toString(), $answer->notFound));
        foreach ($asked as $recording) {
            $id = $recording->recording->toString();
            if (isset($answer->found[$id]) && !$answer->found[$id]->isEmpty()) {
                $found[$id] = isset($found[$id])
                    ? $found[$id]->withMissingFrom($answer->found[$id], $name)
                    : FoundFeatures::from($answer->found[$id], $name);
            } elseif (isset($no[$id]) || isset($answer->found[$id])) {
                $saidNo[$id][] = $name;
            } elseif (null !== $answer->stopped) {
                $unanswered[$id] = $recording;
            } else {
                throw new \LogicException(\sprintf('The key/BPM source %s left recording %s unanswered.', $name, $id));
            }
        }

        return $unanswered;
    }
}
