<?php

declare(strict_types=1);

namespace App\Playback\Domain;

/** What kind of device the DJ's player plays on, as the player bar shows it with an icon; a source's own types fold into these. */
enum DeviceKind: string
{
    case Computer = 'computer';
    case Phone = 'phone';
    case Speaker = 'speaker';
    case Tv = 'tv';
    case Other = 'other';
}
