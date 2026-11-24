<?php

declare(strict_types=1);

namespace App\Library\UI\Http;

use App\Library\Application\Command\UnlinkLabelPlaylist;
use App\Shared\Application\CommandBus;
use App\Shared\UI\CommandBody;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/** Unlink a playlist from a label: 204 (also when it is not linked), or 404 unknown_label. */
#[Route('/api/commands/unlink-label-playlist', name: 'unlink_label_playlist', methods: ['POST'])]
final readonly class UnlinkLabelPlaylistController
{
    public function __construct(private CommandBus $bus)
    {
    }

    public function __invoke(Request $request): Response
    {
        $body = CommandBody::of($request);
        $this->bus->dispatch(new UnlinkLabelPlaylist($body->uuid('labelId'), $body->uuid('playlistId')));

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
