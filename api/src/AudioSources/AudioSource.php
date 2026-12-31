<?php

declare(strict_types=1);

namespace App\AudioSources;

use App\Library\Application\Port\RecordingLookup;

/** One key/BPM source, asked by AudioFeatureChain for the recordings it can take (SourceSettings). */
interface AudioSource
{
    /** The origin stored with every value it finds: the source, and for an analysis its method and version. */
    public function name(): string;

    public function settings(): SourceSettings;

    /**
     * Answers every recording it is handed, found or not found, unless it becomes unavailable part-way: then what it
     * answered so far, and why it stopped (SourceAnswer::$stopped).
     *
     * @param list<RecordingLookup> $recordings only those it can take, at most its batch size
     */
    public function lookup(array $recordings): SourceAnswer;
}
