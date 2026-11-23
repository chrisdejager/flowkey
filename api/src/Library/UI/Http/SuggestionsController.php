<?php

declare(strict_types=1);

namespace App\Library\UI\Http;

use App\Library\Application\Port\CurrentUser;
use App\Library\Application\Query\GetSuggestions;
use App\Library\Domain\PlaylistId;
use App\Library\Domain\Position;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;

/** Mode Suggestions for the track at a position of the source playlist. Label filter and sort follow in slice 6. */
#[Route('/api/playlists/{id}/items/{position}/suggestions', name: 'suggestions',
    requirements: ['id' => Requirement::UUID, 'position' => Requirement::DIGITS], methods: ['GET'])]
final readonly class SuggestionsController
{
    public function __construct(private CurrentUser $user, private GetSuggestions $suggestions)
    {
    }

    public function __invoke(string $id, int $position): JsonResponse
    {
        return new JsonResponse(($this->suggestions)($this->user->id(), PlaylistId::fromString($id), new Position($position)));
    }
}
