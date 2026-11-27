<?php

declare(strict_types=1);

namespace App\Playback\UI\Http;

use App\Playback\Application\Command\Pause;
use App\Shared\Application\CommandBus;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/** Pause the player: 204, or 409 no_active_device. The body is empty (`{}`) and not read. */
#[Route('/api/commands/pause', name: 'pause', methods: ['POST'])]
final readonly class PauseController
{
    public function __construct(private CommandBus $bus)
    {
    }

    public function __invoke(): Response
    {
        $this->bus->dispatch(new Pause());

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
