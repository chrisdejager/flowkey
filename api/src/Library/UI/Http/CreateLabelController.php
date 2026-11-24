<?php

declare(strict_types=1);

namespace App\Library\UI\Http;

use App\Library\Application\Command\CreateLabel;
use App\Shared\Application\CommandBus;
use App\Shared\UI\CommandBody;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/** Create a label: 204 (also for the same id again), or 400 invalid_label_name / 409 label_name_taken. */
#[Route('/api/commands/create-label', name: 'create_label', methods: ['POST'])]
final readonly class CreateLabelController
{
    public function __construct(private CommandBus $bus)
    {
    }

    public function __invoke(Request $request): Response
    {
        $body = CommandBody::of($request);
        $this->bus->dispatch(new CreateLabel($body->uuid('labelId'), $body->string('name')));

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
