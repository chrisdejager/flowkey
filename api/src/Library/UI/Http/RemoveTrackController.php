<?php

declare(strict_types=1);

namespace App\Library\UI\Http;

use App\Library\Application\Command\RemoveTrack;
use App\Library\Domain\Source;
use App\Shared\Application\CommandBus;
use App\Shared\UI\CommandBody;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Remove the one item at a position: 204, or 409 playlist_changed / playlist_not_editable /
 * playlist_holds_other_entries / change_refused, or 503 source_unavailable.
 */
#[Route('/api/commands/remove-track', name: 'remove_track', methods: ['POST'])]
final readonly class RemoveTrackController
{
    public function __construct(private CommandBus $bus)
    {
    }

    public function __invoke(Request $request): Response
    {
        $body = CommandBody::of($request);
        $this->bus->dispatch(new RemoveTrack(
            $body->uuid('playlistId'),
            $body->string('snapshotId'),
            $body->count('position'),
            $body->oneOf('source', Source::class),
            $body->string('reference'),
        ));

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
