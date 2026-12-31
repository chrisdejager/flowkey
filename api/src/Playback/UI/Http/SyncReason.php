<?php

declare(strict_types=1);

namespace App\Playback\UI\Http;

/** The DJ's moment that makes the player bar ask what plays: the window got focus back, or a track ran out on the bar's clock. */
enum SyncReason: string
{
    case Focus = 'focus';
    case TrackEnd = 'track_end';
}
