<?php

declare(strict_types=1);

namespace App\Library\Application\Sync;

use App\Library\Application\Port\LookupAnswer;
use App\Library\Application\Port\RecordingLookup;

/** The key/BPM status of every recording (audio_features), for the lookup (LookUpAudioFeaturesHandler). */
interface AudioFeatureStore
{
    /**
     * @return list<RecordingLookup> recordings in anyone's pool (Liked songs and playlist items) without a key/BPM
     *                               status, each once: the one added last by anyone first, one
     *                               without a date last, then by id
     */
    public function missing(int $limit): array;

    /** A recording with this ISRC (in capitals or not), whatever its status: one lookup by hand (flowkey:audio:analyse). */
    public function recordingWithIsrc(string $isrc): ?RecordingLookup;

    /**
     * A recording called so by one of its artists (the whole title and artist, case ignored), whatever its status: one
     * lookup by hand of a recording without an ISRC. Of several always the same one, the first by id.
     */
    public function recordingByArtistAndTitle(string $artist, string $title): ?RecordingLookup;

    /**
     * Stores the answer: found (each value with its origin) or not found. A recording with a status keeps it (one-way
     * door 4: asked once), so saving an answer twice changes nothing.
     */
    public function save(LookupAnswer $answer, \DateTimeImmutable $now): void;
}
