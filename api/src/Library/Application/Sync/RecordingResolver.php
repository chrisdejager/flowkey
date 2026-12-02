<?php

declare(strict_types=1);

namespace App\Library\Application\Sync;

use App\Library\Application\Port\SourceTrack;
use App\Library\Domain\RecordingId;
use App\Library\Domain\TrackReference;

/**
 * Which recording a source's track is (architecture, one-way door 1): the one already known under this reference,
 * else the one with the same ISRC, else a new one. Recordings merge by ISRC, never split (least confident decision 4).
 * Resolves a playlist's tracks at once, so the lookups and writes are a handful of statements per playlist.
 */
final readonly class RecordingResolver
{
    public function __construct(private RecordingStore $recordings)
    {
    }

    /**
     * @param list<SourceTrack> $tracks
     *
     * @return list<RecordingId> one per track, in the same order
     */
    public function resolveAll(array $tracks): array
    {
        $known = $this->recordings->byReferences(array_map(static fn (SourceTrack $track): TrackReference => $track->reference, $tracks));
        $byIsrc = $this->recordings->byIsrcs($this->isrcsToLookUp($tracks, $known));

        $resolved = $known;
        $new = [];
        $extraReferences = [];
        $ids = [];
        foreach ($tracks as $track) {
            $key = $track->reference->key();
            if (!isset($resolved[$key])) {
                $sameIsrc = null === $track->isrc ? null : ($byIsrc[$track->isrc] ?? null);
                if (null !== $sameIsrc) {
                    $extraReferences[] = [$track->reference, $sameIsrc];
                    $resolved[$key] = $sameIsrc;
                } else {
                    $id = $this->recordings->nextId();
                    $new[$id->toString()] = $track;
                    $resolved[$key] = $id;
                    if (null !== $track->isrc) {
                        $byIsrc[$track->isrc] = $id; // a later track of this batch with the same ISRC is this recording
                    }
                }
            }
            $ids[] = $resolved[$key];
        }

        if ([] !== $new) {
            $this->recordings->addAll($new);
        }
        if ([] !== $extraReferences) {
            $this->recordings->addReferences($extraReferences);
        }

        return $ids;
    }

    /**
     * @param list<SourceTrack>          $tracks
     * @param array<string, RecordingId> $known
     *
     * @return list<string>
     */
    private function isrcsToLookUp(array $tracks, array $known): array
    {
        $isrcs = [];
        foreach ($tracks as $track) {
            if (null !== $track->isrc && !isset($known[$track->reference->key()])) {
                $isrcs[$track->isrc] = $track->isrc;
            }
        }

        return array_values($isrcs);
    }
}
