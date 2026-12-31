<?php

declare(strict_types=1);

namespace App\Library\Domain\Playlist;

/** The name the DJ typed for a new playlist is none (400 invalid_playlist_name): a normal refusal, so it never names the name. */
final class InvalidPlaylistName extends \DomainException
{
    public function __construct()
    {
        parent::__construct('A playlist name has 1 to 100 characters, on one line.');
    }
}
