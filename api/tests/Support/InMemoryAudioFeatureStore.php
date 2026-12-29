<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Library\Application\Port\LookupAnswer;
use App\Library\Application\Port\RecordingLookup;
use App\Library\Application\Sync\AudioFeatureStore;

/** The key/BPM status for unit tests: it hands out the same missing recordings every time and keeps what was saved. */
final class InMemoryAudioFeatureStore implements AudioFeatureStore
{
    /** @var list<int> */
    public array $limits = [];
    /** @var list<array{LookupAnswer, string}> each answer with its moment, to the minute */
    public array $saved = [];
    /** @var list<bool> what $onSave said at each save */
    public array $onSaveSaid = [];
    /** @var (\Closure(): bool)|null */
    public ?\Closure $onSave = null;

    /** @param list<RecordingLookup> $missing */
    public function __construct(private readonly array $missing = [], private readonly ?\Throwable $missingFails = null)
    {
    }

    public function missing(int $limit): array
    {
        $this->limits[] = $limit;
        if (null !== $this->missingFails) {
            throw $this->missingFails;
        }

        return $this->missing;
    }

    /** One of the missing recordings, as the real store finds any recording by its ISRC. */
    public function recordingWithIsrc(string $isrc): ?RecordingLookup
    {
        foreach ($this->missing as $recording) {
            if (strtoupper($isrc) === $recording->isrc) {
                return $recording;
            }
        }

        return null;
    }

    public function save(LookupAnswer $answer, \DateTimeImmutable $now): void
    {
        $this->saved[] = [$answer, $now->format('Y-m-d H:i')];
        if (null !== $this->onSave) {
            $this->onSaveSaid[] = ($this->onSave)();
        }
    }
}
