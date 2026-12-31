<?php

declare(strict_types=1);

namespace App\Library\Application\Port;

/**
 * A key/BPM source stopped answering part-way: it refuses for now (busy) or is down. The recordings it did not answer
 * are asked again from $retryAt on; none of them is marked not found for it (one-way door 13).
 */
final readonly class AudioSourceUnavailable
{
    /** @param string $source its name, as in an origin */
    public function __construct(public string $source, public bool $busy, public \DateTimeImmutable $retryAt)
    {
    }
}
