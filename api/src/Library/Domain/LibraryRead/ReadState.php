<?php

declare(strict_types=1);

namespace App\Library\Domain\LibraryRead;

/**
 * Where a library read is: waiting for the worker, being read, paused until the moment the source named (waiting: its
 * next step is queued for then), or finished either way.
 */
enum ReadState: string
{
    case Queued = 'queued';
    case Running = 'running';
    case Waiting = 'waiting';
    case Done = 'done';
    case Failed = 'failed';
}
