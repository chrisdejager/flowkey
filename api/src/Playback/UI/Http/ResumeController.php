<?php

declare(strict_types=1);

namespace App\Playback\UI\Http;

use App\Playback\Application\Command\Resume;
use App\Shared\Application\CommandBus;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/** Go on where the DJ's player paused: 204, or 409 no_active_device. The body is empty (`{}`) and not read. */
#[Route('/api/commands/resume', name: 'resume', methods: ['POST'])]
final readonly class ResumeController
{
    public function __construct(private CommandBus $bus)
    {
    }

    public function __invoke(): Response
    {
        $this->bus->dispatch(new Resume());

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
