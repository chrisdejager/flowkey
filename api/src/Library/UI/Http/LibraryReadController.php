<?php

declare(strict_types=1);

namespace App\Library\UI\Http;

use App\Library\Application\Port\CurrentUser;
use App\Library\Application\Query\LibraryReadQuery;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;

/** The DJ's latest library read, which the sidebar asks after while it is on its way (every 2 s, rarely while it waits). */
#[Route('/api/sync', name: 'library_read', methods: ['GET'])]
final readonly class LibraryReadController
{
    public function __construct(private CurrentUser $user, private LibraryReadQuery $reads)
    {
    }

    public function __invoke(): JsonResponse
    {
        return new JsonResponse($this->reads->latest($this->user->id()) ?? throw new NotFoundHttpException('No library read yet.'));
    }
}
