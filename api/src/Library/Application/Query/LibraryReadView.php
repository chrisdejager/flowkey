<?php

declare(strict_types=1);

namespace App\Library\Application\Query;

/** Where her latest library read is (GET /api/sync); the reading screen and "Refresh" follow it. */
final readonly class LibraryReadView
{
    /**
     * @param 'queued'|'running'|'done'|'failed' $state
     * @param string|null                        $finishedAt ISO 8601, once done or failed
     * @param string|null                        $error      a code once failed: source_error
     */
    public function __construct(public string $state, public ?string $finishedAt, public ?string $error)
    {
    }
}
