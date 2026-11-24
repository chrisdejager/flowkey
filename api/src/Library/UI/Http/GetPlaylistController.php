<?php

declare(strict_types=1);

namespace App\Library\UI\Http;

use App\Library\Application\Port\CurrentUser;
use App\Library\Application\Query\PlaylistDetailQuery;
use App\Library\Domain\PlaylistId;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;

/** One playlist with every item: the source playlist of the set page. */
#[Route('/api/playlists/{id}', name: 'get_playlist', requirements: ['id' => Requirement::UUID], methods: ['GET'])]
final readonly class GetPlaylistController
{
    public function __construct(private CurrentUser $user, private PlaylistDetailQuery $playlists)
    {
    }

    public function __invoke(string $id): JsonResponse
    {
        return new JsonResponse($this->playlists->get($this->user->id(), PlaylistId::fromString($id)));
    }
}
