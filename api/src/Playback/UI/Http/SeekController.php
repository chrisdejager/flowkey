<?php

declare(strict_types=1);

namespace App\Playback\UI\Http;

use App\Playback\Application\Command\Seek;
use App\Shared\Application\CommandBus;
use App\Shared\UI\CommandBody;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/** Continue the current track from a position: 204, or 409 no_active_device. */
#[Route('/api/commands/seek', name: 'seek', methods: ['POST'])]
final readonly class SeekController
{
    public function __construct(private CommandBus $bus)
    {
    }

    public function __invoke(Request $request): Response
    {
        $this->bus->dispatch(new Seek(CommandBody::of($request)->count('positionMs')));

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
