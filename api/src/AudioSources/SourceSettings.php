<?php

declare(strict_types=1);

namespace App\AudioSources;

use App\Library\Application\Port\RecordingLookup;

/**
 * A source's settings that the chain needs: what it finds a recording by, and how many recordings it takes per
 * request. How fast it may be asked lives in its own client (CallPacer).
 */
final readonly class SourceSettings
{
    /** @param list<LookupField> $needsOneOf a recording is passed when it has at least one */
    public function __construct(public array $needsOneOf, public int $batchSize)
    {
        if ([] === $needsOneOf) {
            throw new \InvalidArgumentException('A key/BPM source finds a recording by at least one field.');
        }
        if ($batchSize < 1) {
            throw new \InvalidArgumentException(\sprintf('A batch holds at least one recording, got %d.', $batchSize));
        }
    }

    public function takes(RecordingLookup $recording): bool
    {
        foreach ($this->needsOneOf as $field) {
            if ($field->isIn($recording)) {
                return true;
            }
        }

        return false;
    }
}
