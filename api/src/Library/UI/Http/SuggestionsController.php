<?php

declare(strict_types=1);

namespace App\Library\UI\Http;

use App\Library\Application\Port\CurrentUser;
use App\Library\Application\Query\GetSuggestions;
use App\Library\Domain\InvalidValue;
use App\Library\Domain\LabelId;
use App\Library\Domain\Matching\LabelFilter;
use App\Library\Domain\Matching\SuggestionSort;
use App\Library\Domain\PlaylistId;
use App\Library\Domain\Position;
use App\Shared\UI\InvalidQuery;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;

/**
 * Mode Suggestions for the track at a position of the source playlist. `labels` is a comma-separated list of label ids
 * (none: no filter), `sort` is found (default), release or bpm; anything else answers 400 invalid_query.
 */
#[Route('/api/playlists/{id}/items/{position}/suggestions', name: 'suggestions',
    requirements: ['id' => Requirement::UUID, 'position' => Requirement::DIGITS], methods: ['GET'])]
final readonly class SuggestionsController
{
    public function __construct(private CurrentUser $user, private GetSuggestions $suggestions)
    {
    }

    public function __invoke(Request $request, string $id, int $position): JsonResponse
    {
        $filter = $this->filter($request->query->getString('labels'));
        $sort = $this->sort($request->query->getString('sort', SuggestionSort::NewestFound->value));

        return new JsonResponse(($this->suggestions)($this->user->id(), PlaylistId::fromString($id), new Position($position), $filter, $sort));
    }

    private function filter(string $labels): LabelFilter
    {
        if ('' === $labels) {
            return LabelFilter::none();
        }
        try {
            return LabelFilter::of(...array_map(LabelId::fromString(...), explode(',', $labels)));
        } catch (InvalidValue $invalid) {
            throw new InvalidQuery('labels is a comma-separated list of label ids.', previous: $invalid);
        }
    }

    private function sort(string $sort): SuggestionSort
    {
        return SuggestionSort::tryFrom($sort) ?? throw new InvalidQuery('sort is found, release or bpm.');
    }
}
