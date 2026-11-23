<?php

declare(strict_types=1);

namespace App\Library\Application\Sync;

use App\Library\Application\Port\SourceTrack;
use App\Library\Domain\RecordingId;

/**
 * Which recording a source's track is (architecture, one-way door 1): the one already known under this reference,
 * else the one with the same ISRC, else a new one. Recordings merge by ISRC, never split (least confident decision 4).
 */
final readonly class RecordingResolver
{
    public function __construct(private RecordingStore $recordings)
    {
    }

    public function resolve(SourceTrack $track): RecordingId
    {
        $known = $this->recordings->byReference($track->reference);
        if (null !== $known) {
            return $known;
        }

        $sameIsrc = null === $track->isrc ? null : $this->recordings->byIsrc($track->isrc);
        if (null !== $sameIsrc) {
            $this->recordings->addReference($track->reference, $sameIsrc);

            return $sameIsrc;
        }

        $new = $this->recordings->nextId();
        $this->recordings->add($new, $track);

        return $new;
    }
}
