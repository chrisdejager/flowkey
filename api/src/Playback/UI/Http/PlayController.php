<?php

declare(strict_types=1);

namespace App\Playback\UI\Http;

use App\Library\Application\Port\CurrentUser;
use App\Library\Application\Query\PlaylistsQuery;
use App\Library\Domain\PlaylistId;
use App\Playback\Application\Command\Play;
use App\Shared\Application\CommandBus;
use App\Shared\UI\CommandBody;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Play a track from a position, with `playlistId` in that playlist of the DJ's: 204, 404 unknown_playlist, or 409
 * no_active_device. Playback knows nothing of Library, so the playlist's source reference is looked up here.
 */
#[Route('/api/commands/play', name: 'play', methods: ['POST'])]
final readonly class PlayController
{
    public function __construct(private CommandBus $bus, private CurrentUser $user, private PlaylistsQuery $playlists)
    {
    }

    public function __invoke(Request $request): Response
    {
        $body = CommandBody::of($request);
        $source = $body->string('source');
        $reference = $body->string('reference');
        $positionMs = $body->count('positionMs');
        $playlistId = $body->optionalUuid('playlistId');
        $in = null === $playlistId ? null : $this->playlists->reference($this->user->id(), PlaylistId::fromString($playlistId));
        $this->bus->dispatch(new Play($source, $reference, $positionMs, $in?->source->value, $in?->externalId));

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
