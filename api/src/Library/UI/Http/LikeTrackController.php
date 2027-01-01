<?php

declare(strict_types=1);

namespace App\Library\UI\Http;

use App\Library\Application\Command\LikeTrack;
use App\Library\Domain\Source;
use App\Shared\Application\CommandBus;
use App\Shared\UI\CommandBody;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/** Add a track to the DJ's Liked songs: 204 (also when it is there already), or 409 permission_missing / change_refused. */
#[Route('/api/commands/like-track', name: 'like_track', methods: ['POST'])]
final readonly class LikeTrackController
{
    public function __construct(private CommandBus $bus)
    {
    }

    public function __invoke(Request $request): Response
    {
        $body = CommandBody::of($request);
        $this->bus->dispatch(new LikeTrack($body->oneOf('source', Source::class), $body->string('reference')));

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
