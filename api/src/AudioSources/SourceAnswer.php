<?php

declare(strict_types=1);

namespace App\AudioSources;

use App\Library\Application\Port\AudioFeatures;
use App\Library\Domain\RecordingId;

/** One source's answer to a batch. */
final readonly class SourceAnswer
{
    /**
     * @param array<string, AudioFeatures> $found    by recording id
     * @param list<RecordingId>            $notFound
     */
    public function __construct(public array $found, public array $notFound)
    {
    }
}
