<?php

declare(strict_types=1);

namespace App\Playback\UI\Http;

use App\Playback\Application\Command\PlayOn;
use App\Shared\Application\CommandBus;
use App\Shared\UI\CommandBody;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Move what plays to one of the DJ's devices (`deviceId`, as GET /api/player/devices gave it): 204, 404 unknown_device
 * when it went away, or 409 no_active_device. One `player.transferred` line when it moved.
 */
#[Route('/api/commands/play-on', name: 'play_on', methods: ['POST'])]
final readonly class PlayOnController
{
    public function __construct(private CommandBus $bus, private LoggerInterface $logger)
    {
    }

    public function __invoke(Request $request): Response
    {
        $deviceId = CommandBody::of($request)->string('deviceId');
        $this->bus->dispatch(new PlayOn($deviceId));
        $this->logger->info('player.transferred', ['device' => $deviceId]);

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
