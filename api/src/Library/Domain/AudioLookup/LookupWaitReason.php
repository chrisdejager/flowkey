<?php

declare(strict_types=1);

namespace App\Library\Domain\AudioLookup;

/**
 * Why the key/BPM lookup waits: a key/BPM source refused for now (too many requests), or one is down (it does not
 * answer, or not as agreed).
 */
enum LookupWaitReason: string
{
    case SourceBusy = 'source_busy';
    case SourceDown = 'source_down';
}
