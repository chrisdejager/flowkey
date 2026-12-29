<?php

declare(strict_types=1);

namespace App\Library\Application\Port;

/** What the key/BPM sources said about a batch of recordings: found, with the origin of each value, or not found. */
final readonly class LookupAnswer
{
    /**
     * @param array<string, FoundFeatures> $found    by recording id
     * @param array<string, string>        $notFound by recording id: every source that could take it said no; the
     *                                               value is the origin stored with it, those sources' names
     */
    public function __construct(public array $found, public array $notFound)
    {
    }
}
