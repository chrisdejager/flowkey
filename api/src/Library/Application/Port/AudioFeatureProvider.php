<?php

declare(strict_types=1);

namespace App\Library\Application\Port;

/**
 * Where key and BPM come from: the enabled key/BPM sources (App\AudioSources\AudioFeatureChain, FLOWKEY_AUDIO_SOURCES).
 * Asked once per recording: the answer, found or not, is stored with its origin per value (architecture, one-way
 * doors 4 and 11), so a recording is never asked twice.
 */
interface AudioFeatureProvider
{
    /** @param list<RecordingLookup> $recordings */
    public function lookup(array $recordings): LookupAnswer;
}
