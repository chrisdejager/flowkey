<?php

declare(strict_types=1);

namespace App\Library\Application\Sync;

use App\Library\Application\Port\SourceTrack;
use App\Library\Domain\RecordingId;
use App\Library\Domain\TrackReference;

/** The global recordings and their source references, as the sync writes them (DbalRecordingStore). */
interface RecordingStore
{
    public function nextId(): RecordingId;

    public function byReference(TrackReference $reference): ?RecordingId;

    public function byIsrc(string $isrc): ?RecordingId;

    /** A new recording with the track's details, known under the track's reference. */
    public function add(RecordingId $id, SourceTrack $track): void;

    /** One more reference for a recording that is already there. */
    public function addReference(TrackReference $reference, RecordingId $recording): void;
}
