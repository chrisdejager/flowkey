<?php

declare(strict_types=1);

namespace App\Library\UI\Http;

use App\Library\Application\Port\CurrentUser;
use App\Library\Application\Query\LibrarySearchQuery;
use App\Library\Domain\PlaylistId;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;

/**
 * Searching the DJ's whole library for a track to put in this playlist: `{ tracks, total }`, newest found first. `q` is
 * looked for in title and artists; without it the DJ's newest finds. A `q` that is no text answers 400 invalid_query.
 */
#[Route('/api/playlists/{id}/library-tracks', name: 'library_tracks', requirements: ['id' => Requirement::UUID], methods: ['GET'])]
final readonly class LibraryTracksController
{
    public function __construct(private CurrentUser $user, private LibrarySearchQuery $library)
    {
    }

    public function __invoke(Request $request, string $id): JsonResponse
    {
        return new JsonResponse($this->library->find($this->user->id(), PlaylistId::fromString($id), SearchText::in($request)));
    }
}
