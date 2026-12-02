<?php

declare(strict_types=1);

namespace App\Library\Application\Sync;

use App\Library\Application\Port\SourceTrack;
use App\Library\Domain\RecordingId;
use App\Library\Domain\TrackReference;

/**
 * The global recordings and their source references, as the sync writes them (DbalRecordingStore). The batch methods
 * take a whole playlist at once: a few statements per playlist instead of a few per track.
 */
interface RecordingStore
{
    public function nextId(): RecordingId;

    public function byReference(TrackReference $reference): ?RecordingId;

    /**
     * The recordings these references are already known under.
     *
     * @param list<TrackReference> $references
     *
     * @return array<string, RecordingId> by TrackReference::key()
     */
    public function byReferences(array $references): array;

    /**
     * The recording with each ISRC; should a source give one ISRC to two songs, the oldest recording.
     *
     * @param list<string> $isrcs
     *
     * @return array<string, RecordingId> by ISRC
     */
    public function byIsrcs(array $isrcs): array;

    /**
     * New recordings with the tracks' details, each known under its track's reference.
     *
     * @param array<string, SourceTrack> $tracks by the new recording's id
     */
    public function addAll(array $tracks): void;

    /**
     * More references for recordings that are already there.
     *
     * @param list<array{TrackReference, RecordingId}> $references
     */
    public function addReferences(array $references): void;
}
