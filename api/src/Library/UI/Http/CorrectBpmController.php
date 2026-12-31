<?php

declare(strict_types=1);

namespace App\Library\UI\Http;

use App\Library\Application\Command\CorrectBpm;
use App\Library\Domain\BpmFactor;
use App\Shared\Application\CommandBus;
use App\Shared\UI\CommandBody;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Correct a recording's BPM for the DJ: `{recordingId, factor}` with factor 0.5, 2 or 1 (no correction); 204, also for
 * the same factor again, or 400 invalid_command. A recording the index does not know is a client bug (500).
 */
#[Route('/api/commands/correct-bpm', name: 'correct_bpm', methods: ['POST'])]
final readonly class CorrectBpmController
{
    public function __construct(private CommandBus $bus)
    {
    }

    public function __invoke(Request $request): Response
    {
        $body = CommandBody::of($request);
        $factors = [BpmFactor::NONE, ...array_map(static fn (BpmFactor $factor): float => $factor->number(), BpmFactor::cases())];
        $this->bus->dispatch(new CorrectBpm($body->uuid('recordingId'), $body->numberIn('factor', ...$factors)));

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
