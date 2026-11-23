<?php

declare(strict_types=1);

namespace App\Library\UI\Http;

use App\Library\Domain\Playlist\NoItemAtPosition;
use App\Library\Domain\Playlist\UnknownPlaylist;
use App\Shared\UI\ErrorCodeMap;

/** The Library's refusals as the API answers them. */
final class LibraryErrorCodes implements ErrorCodeMap
{
    public function map(): array
    {
        return [
            UnknownPlaylist::class => [404, 'unknown_playlist'],
            NoItemAtPosition::class => [404, 'no_item_at_position'],
        ];
    }
}
