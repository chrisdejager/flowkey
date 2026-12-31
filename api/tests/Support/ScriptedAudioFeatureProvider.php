<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Library\Application\Port\AudioFeatureProvider;
use App\Library\Application\Port\LookupAnswer;
use App\Library\Application\Port\RecordingLookup;

/** A key/BPM provider for unit tests: it gives the same answer every time, or throws, and keeps what it was asked. */
final class ScriptedAudioFeatureProvider implements AudioFeatureProvider
{
    /** @var list<list<string>> the recordings' ids, per call */
    public array $asked = [];

    public function __construct(private readonly LookupAnswer|\Throwable $answer)
    {
    }

    public function lookup(array $recordings): LookupAnswer
    {
        $this->asked[] = array_map(static fn (RecordingLookup $recording): string => $recording->recording->toString(), $recordings);
        if ($this->answer instanceof \Throwable) {
            throw $this->answer;
        }

        return $this->answer;
    }
}
