<?php

declare(strict_types=1);

namespace App\Library\Infrastructure\Dbal\Query;

/**
 * The BPM the DJ sees and matching uses, in SQL (spec, US10): the provider's BPM times their correction (BpmFactor), 1
 * when the DJ made none. Shared by the playlist, the suggestions and the search in the DJ's library, so every list and
 * the matching mean the same BPM.
 */
final class CorrectedBpm
{
    /** For a query that has the recording as `r` and the user as :user: the DJ's correction of it as `bc`, if there is one. */
    public const string JOIN = 'LEFT JOIN bpm_correction bc ON bc.user_id = :user AND bc.recording_id = r.id';

    /** The corrected BPM of `af` (audio_features); null when the provider has none. */
    public const string BPM = 'af.bpm * coalesce(bc.factor, 1)';

    /** A select column "bpm_factor": the DJ's factor, 1 when the DJ made no correction. */
    public const string FACTOR = 'coalesce(bc.factor, 1) AS bpm_factor';
}
