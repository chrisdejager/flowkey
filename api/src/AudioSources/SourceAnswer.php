<?php

declare(strict_types=1);

namespace App\AudioSources;

use App\Library\Application\Port\AudioFeatures;
use App\Library\Application\Port\AudioSourceUnavailable;
use App\Library\Domain\RecordingId;

/** One source's answer to a batch: every recording found or not found, or, when it stopped part-way, those before that. */
final readonly class SourceAnswer
{
    /**
     * @param array<string, AudioFeatures> $found    by recording id
     * @param list<RecordingId>            $notFound
     * @param ?AudioSourceUnavailable      $stopped  why the recordings in neither list were not answered
     */
    public function __construct(public array $found, public array $notFound, public ?AudioSourceUnavailable $stopped = null)
    {
    }
}
