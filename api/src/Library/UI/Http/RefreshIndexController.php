<?php

declare(strict_types=1);

namespace App\Library\UI\Http;

use App\Library\Application\Command\RefreshIndex;
use App\Shared\Application\CommandBus;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/** The sidebar's Refresh: queues a read of the DJ's library and answers 204 at once; GET /api/sync follows the read. */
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
