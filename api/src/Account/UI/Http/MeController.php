<?php

declare(strict_types=1);

namespace App\Account\UI\Http;

use App\Account\UI\Security\SecurityUser;
use App\Shared\Infrastructure\SourceAdapters;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/**
 * What the web asks first: who is logged in (else 401 not_logged_in, JsonEntryPoint), whether this environment runs
 * on test data and whether it is the public demo (FLOWKEY_DEMO): which banner shows. The DJ's first library read runs while the DJ works: the sidebar follows it (GET /api/sync).
 */
#[Route('/api/me', name: 'me', methods: ['GET'])]
final readonly class MeController
{
    /** @param bool $demo FLOWKEY_DEMO */
    public function __construct(private SourceAdapters $adapters, private bool $demo)
    {
    }

    public function __invoke(#[CurrentUser] SecurityUser $user): JsonResponse
    {
        return new JsonResponse([
            'name' => $user->displayName(),
            'testData' => $this->adapters->isFake(),
            'demo' => $this->demo,
        ]);
    }
}
