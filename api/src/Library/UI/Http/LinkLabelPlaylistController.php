<?php

declare(strict_types=1);

namespace App\Library\UI\Http;

use App\Library\Application\Command\LinkLabelPlaylist;
use App\Shared\Application\CommandBus;
use App\Shared\UI\CommandBody;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/** Link a playlist to a label: 204 (also when it is linked already), or 404 unknown_label / unknown_playlist. */
#[Route('/api/commands/link-label-playlist', name: 'link_label_playlist', methods: ['POST'])]
final readonly class LinkLabelPlaylistController
{
    public function __construct(private CommandBus $bus)
    {
    }

    public function __invoke(Request $request): Response
    {
        $body = CommandBody::of($request);
        $this->bus->dispatch(new LinkLabelPlaylist($body->uuid('labelId'), $body->uuid('playlistId')));

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
