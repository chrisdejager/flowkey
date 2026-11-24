<?php

declare(strict_types=1);

namespace App\Library\UI\Http;

use App\Library\Application\Port\CurrentUser;
use App\Library\Application\Query\PlaylistsQuery;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

/** The playlist picker: her playlists to open as source playlist (name, track count, editable). */
#[Route('/api/playlists', name: 'list_playlists', methods: ['GET'])]
final readonly class ListPlaylistsController
{
    public function __construct(private CurrentUser $user, private PlaylistsQuery $playlists)
    {
    }

    public function __invoke(): JsonResponse
    {
        return new JsonResponse($this->playlists->forUser($this->user->id()));
    }
}
