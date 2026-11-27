<?php

declare(strict_types=1);

namespace App\Library\UI\Http;

use App\Library\Application\Command\RefreshSourcePlaylist;
use App\Shared\Application\CommandBus;
use App\Shared\UI\CommandBody;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/** Sync 2 for the open source playlist: 204 (whether or not it changed; the web reads the playlist after it), or 404 unknown_playlist. */
#[Route('/api/commands/refresh-source-playlist', name: 'refresh_source_playlist', methods: ['POST'])]
final readonly class RefreshSourcePlaylistController
{
    public function __construct(private CommandBus $bus)
    {
    }

    public function __invoke(Request $request): Response
    {
        $this->bus->dispatch(new RefreshSourcePlaylist(CommandBody::of($request)->uuid('playlistId')));

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
