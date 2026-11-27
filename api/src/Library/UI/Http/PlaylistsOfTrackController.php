<?php

declare(strict_types=1);

namespace App\Library\UI\Http;

use App\Library\Application\Port\CurrentUser;
use App\Library\Application\Query\PlaylistsOfTrackQuery;
use App\Library\Domain\PlaylistId;
use App\Library\Domain\Position;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;

/** Mode Playlists: the other playlists that hold the track at a position of the source playlist, alphabetically. */
#[Route('/api/playlists/{id}/items/{position}/playlists', name: 'playlists_of_track',
    requirements: ['id' => Requirement::UUID, 'position' => Requirement::DIGITS], methods: ['GET'])]
final readonly class PlaylistsOfTrackController
{
    public function __construct(private CurrentUser $user, private PlaylistsOfTrackQuery $playlists)
    {
    }

    public function __invoke(string $id, int $position): JsonResponse
    {
        return new JsonResponse($this->playlists->at($this->user->id(), PlaylistId::fromString($id), new Position($position)));
    }
}
