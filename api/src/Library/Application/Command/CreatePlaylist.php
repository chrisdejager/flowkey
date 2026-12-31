<?php

declare(strict_types=1);

namespace App\Library\Application\Command;

use App\Shared\Application\NotLogged;

/** Make an empty playlist (POST /api/commands/create-playlist). The client makes the id, so a retry is a no-op. */
final readonly class CreatePlaylist
{
    public function __construct(public string $playlistId, #[NotLogged] public string $name)
    {
    }
}
