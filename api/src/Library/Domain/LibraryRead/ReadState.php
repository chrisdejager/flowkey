<?php

declare(strict_types=1);

namespace App\Library\Domain\LibraryRead;

/** Where a library read is: waiting for the worker, being read, or finished either way. */
enum ReadState: string
{
    case Queued = 'queued';
    case Running = 'running';
    case Done = 'done';
    case Failed = 'failed';
}
