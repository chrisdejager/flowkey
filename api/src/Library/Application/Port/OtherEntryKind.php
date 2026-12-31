<?php

declare(strict_types=1);

namespace App\Library\Application\Port;

/** What an other entry of a playlist is (OtherEntry); the value is what the index stores and the API hands out. */
enum OtherEntryKind: string
{
    /** A file on the DJ's computer that their source's app plays (Spotify: a local file). */
    case LocalFile = 'local_file';
    /** A podcast episode. */
    case Episode = 'episode';
    /** A track the source removed, or an entry the source hands out empty. */
    case Unavailable = 'unavailable';
}
