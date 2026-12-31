<?php

declare(strict_types=1);

namespace App\Library\Application\Port;

/**
 * What the key/BPM sources said about a batch of recordings: found, with the origin of each value, or not found. When a
 * source became unavailable part-way, $stopped says so and the recordings in neither list were not asked, or not to the
 * end: nothing is stored for them, so a later step asks them again.
 */
final readonly class LookupAnswer
{
    /**
     * @param array<string, FoundFeatures> $found    by recording id
     * @param array<string, string>        $notFound by recording id: every source that could take it said no; the
     *                                               value is the origin stored with it, those sources' names
     * @param ?AudioSourceUnavailable      $stopped  why some recordings are in neither list; null: every one is in one
     */
    public function __construct(public array $found, public array $notFound, public ?AudioSourceUnavailable $stopped = null)
    {
    }
}
