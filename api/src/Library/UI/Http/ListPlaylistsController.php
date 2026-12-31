<?php

declare(strict_types=1);

namespace App\Library\UI\Http;

use App\Library\Application\Port\CurrentUser;
use App\Library\Application\Query\PlaylistPage;
use App\Library\Application\Query\PlaylistsQuery;
use App\Library\Domain\InvalidValue;
use App\Library\Domain\PlaylistId;
use App\Shared\UI\InvalidQuery;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Her playlists to open as source playlist or to link to a label (name, track count, editable), a page at a time:
 * `{ items, total }`, in her library's order. `q` searches the name (case-insensitive), `offset` (default 0) and `limit`
 * (1–100, default 20) choose the page. `ids` (a comma-separated list of at most 20 playlist ids) asks for those instead,
 * in that order: the recently opened ones in the sidebar. Anything else answers 400 invalid_query.
 */
#[Route('/api/playlists', name: 'list_playlists', methods: ['GET'])]
final readonly class ListPlaylistsController
{
    private const int DEFAULT_LIMIT = 20;
    private const int MAX_LIMIT = 100;
    private const int MAX_IDS = 20;

    public function __construct(private CurrentUser $user, private PlaylistsQuery $playlists)
    {
    }

    public function __invoke(Request $request): JsonResponse
    {
        if ($request->query->has('ids')) {
            $playlists = $this->playlists->byIds($this->user->id(), $this->ids($request->query->getString('ids')));

            return new JsonResponse(new PlaylistPage($playlists, \count($playlists)));
        }

        return new JsonResponse($this->playlists->page(
            $this->user->id(),
            $this->search($request->query->getString('q')),
            $this->number($request, 'offset', 0, 0, \PHP_INT_MAX),
            $this->number($request, 'limit', self::DEFAULT_LIMIT, 1, self::MAX_LIMIT),
        ));
    }

    /** @return list<PlaylistId> */
    private function ids(string $ids): array
    {
        $list = explode(',', $ids);
        if (\count($list) > self::MAX_IDS) {
            throw new InvalidQuery(\sprintf('ids holds at most %d playlist ids.', self::MAX_IDS));
        }
        try {
            return array_map(PlaylistId::fromString(...), $list);
        } catch (InvalidValue $invalid) {
            throw new InvalidQuery('ids is a comma-separated list of playlist ids.', previous: $invalid);
        }
    }

    /** Text to look for in the names: valid UTF-8 without a NUL byte, which the database refuses or cuts at. */
    private function search(string $search): string
    {
        return mb_check_encoding($search, 'UTF-8') && !str_contains($search, "\0")
            ? $search
            : throw new InvalidQuery('q is text (UTF-8) without a NUL byte.');
    }

    private function number(Request $request, string $name, int $default, int $min, int $max): int
    {
        $value = $request->query->filter($name, $default, \FILTER_VALIDATE_INT, ['flags' => \FILTER_NULL_ON_FAILURE, 'options' => ['min_range' => $min, 'max_range' => $max]]);

        return \is_int($value) ? $value : throw new InvalidQuery(\sprintf('%s is a whole number from %d to %d.', $name, $min, $max));
    }
}
