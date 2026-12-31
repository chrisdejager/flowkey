<?php

declare(strict_types=1);

namespace App\Library\Domain\AudioLookup;

/**
 * Where the key/BPM lookup is: nothing to do, its first step on its way to the worker, working through the recordings
 * without a key/BPM status, one step after the other, or waiting for a busy or failing key/BPM source.
 */
enum LookupState: string
{
    case Idle = 'idle';
    case Queued = 'queued';
    case Running = 'running';
    case Waiting = 'waiting';
}
