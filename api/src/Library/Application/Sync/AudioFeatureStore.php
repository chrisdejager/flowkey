<?php

declare(strict_types=1);

namespace App\Library\Application\Sync;

use App\Library\Application\Port\AudioFeatures;
use App\Library\Application\Port\RecordingLookup;
use App\Library\Domain\UserId;

interface AudioFeatureStore
{
    /** @return list<RecordingLookup> recordings in her playlists or Liked songs without key/BPM status, Liked songs first */
    public function missing(UserId $user, int $limit): array;

    /**
     * Stores the answer for every looked-up recording: found (with what was found) or not found.
     *
     * @param list<RecordingLookup>        $lookedUp
     * @param array<string, AudioFeatures> $found    by recording id
     */
    public function save(string $origin, array $lookedUp, array $found): void;
}
