<?php

declare(strict_types=1);

namespace App\Library\Domain\LibraryRead;

/**
 * Why a library read waits: the source asked Flowkey to wait (Spotify's 429 and its Retry-After, its block), or the
 * reads used their share of the source's calls of the last 24 hours (the budget), so the rest stays free for the DJ's
 * own actions. The sidebar says which.
 */
enum WaitReason: string
{
    case SourceBusy = 'source_busy';
    case Budget = 'budget';
}
