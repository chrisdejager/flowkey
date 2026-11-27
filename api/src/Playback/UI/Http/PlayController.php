<?php

declare(strict_types=1);

namespace App\Playback\UI\Http;

use App\Playback\Application\Command\Play;
use App\Shared\Application\CommandBus;
use App\Shared\UI\CommandBody;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/** Play a track from a position: 204, or 409 no_active_device. */
#[Route('/api/commands/play', name: 'play', methods: ['POST'])]
final readonly class PlayController
{
    public function __construct(private CommandBus $bus)
    {
    }

    public function __invoke(Request $request): Response
    {
        $body = CommandBody::of($request);
        $this->bus->dispatch(new Play($body->string('source'), $body->string('reference'), $body->count('positionMs')));

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
