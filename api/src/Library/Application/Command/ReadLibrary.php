<?php

declare(strict_types=1);

namespace App\Library\Application\Command;

/**
 * Read the DJ's library for a queued run: handled by the worker, from the async transport library_reads
 * (config/packages/messenger.yaml), never in a web request.
 */
final readonly class ReadLibrary
{
    public function __construct(public string $readId)
    {
    }
}
