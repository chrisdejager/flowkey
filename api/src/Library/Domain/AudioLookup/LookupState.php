<?php

declare(strict_types=1);

namespace App\Library\Domain\AudioLookup;

/**
 * Where the key/BPM lookup is: nothing to do, its first step waiting for the worker, or working through the recordings
 * without a key/BPM status, one step after the other.
 */
enum LookupState: string
{
    case Idle = 'idle';
    case Queued = 'queued';
    case Running = 'running';
}
