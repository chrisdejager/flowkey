<?php

declare(strict_types=1);

namespace App\Library\Application\Port;

/**
 * Where key and BPM come from (phase 1: FakeAudioFeatureProvider; later a real provider). Asked once per recording:
 * the answer, found or not, is stored with the provider's name as origin (architecture, one-way door 4).
 */
interface AudioFeatureProvider
{
    /** Stored as the origin of every value it hands out. */
    public function name(): string;

    /**
     * @param list<RecordingLookup> $recordings
     *
     * @return array<string, AudioFeatures> by recording id; a recording that is missing was not found
     */
    public function lookup(array $recordings): array;
}
