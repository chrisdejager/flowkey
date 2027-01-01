<?php

declare(strict_types=1);

namespace App\Library\UI\Http;

use App\Library\Application\Port\CurrentUser;
use App\Library\Application\Query\IndexStatusQuery;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

/** The sidebar's index status: the DJ's tracks and how many have a key and BPM, and whether more are being looked up. */
#[Route('/api/index', name: 'index_status', methods: ['GET'])]
final readonly class IndexStatusController
{
    public function __construct(private CurrentUser $user, private IndexStatusQuery $status)
    {
    }

    public function __invoke(): JsonResponse
    {
        return new JsonResponse($this->status->forUser($this->user->id()));
    }
}
