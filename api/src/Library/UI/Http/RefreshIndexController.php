<?php

declare(strict_types=1);

namespace App\Library\UI\Http;

use App\Library\Application\Command\RefreshIndex;
use App\Shared\Application\CommandBus;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/** The header's Refresh: sync 1 for all her playlists and Liked songs, answered when it is done (204). */
#[Route('/api/commands/refresh-index', name: 'refresh_index', methods: ['POST'])]
final readonly class RefreshIndexController
{
    public function __construct(private CommandBus $bus)
    {
    }

    public function __invoke(): Response
    {
        $this->bus->dispatch(new RefreshIndex());

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
