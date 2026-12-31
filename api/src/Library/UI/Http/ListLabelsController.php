<?php

declare(strict_types=1);

namespace App\Library\UI\Http;

use App\Library\Application\Port\CurrentUser;
use App\Library\Application\Query\LabelsQuery;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

/** The labels screen: the DJ's labels with the playlists that feed them. */
#[Route('/api/labels', name: 'list_labels', methods: ['GET'])]
final readonly class ListLabelsController
{
    public function __construct(private CurrentUser $user, private LabelsQuery $labels)
    {
    }

    public function __invoke(): JsonResponse
    {
        return new JsonResponse($this->labels->forUser($this->user->id()));
    }
}
