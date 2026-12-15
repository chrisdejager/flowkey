<?php

declare(strict_types=1);

namespace App\Account\UI\Http;

use App\Account\UI\Security\SecurityUser;
use App\Library\Application\Query\LibraryReadQuery;
use App\Shared\Infrastructure\SourceAdapters;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/**
 * What the web asks first: who is logged in (else 401 not_logged_in, JsonEntryPoint), whether this environment runs
 * on test data (the banner), and whether her library has been read once (else the reading screen).
 */
#[Route('/api/me', name: 'me', methods: ['GET'])]
final readonly class MeController
{
    public function __construct(private LibraryReadQuery $reads, private SourceAdapters $adapters)
    {
    }

    public function __invoke(#[CurrentUser] SecurityUser $user): JsonResponse
    {
        return new JsonResponse([
            'name' => $user->displayName(),
            'testData' => $this->adapters->isFake(),
            'library' => $this->reads->hasFinishedOnce($user->id()) ? 'ready' : 'reading',
        ]);
    }
}
