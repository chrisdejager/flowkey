<?php

declare(strict_types=1);

namespace App\Shared\UI\Http;

use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Where the source of the version that runs is: the AGPL offer (section 13) behind the "Source code" link in the
 * footer of every screen, the login screen too, so it needs no login (security.yaml). A fact about the running
 * build, not about any context's model: two settings, no domain. FLOWKEY_COMMIT is the deployed commit
 * (compose.deploy.yml passes DEPLOY_SHA; `local` elsewhere); FLOWKEY_SOURCE_URL the repository, which a fork that runs
 * its own changes points at itself (docs/deploy.md).
 */
#[Route('/api/about', name: 'about', methods: ['GET'])]
final readonly class AboutController
{
    /**
     * @param string $sourceUrl FLOWKEY_SOURCE_URL
     * @param string $commit    FLOWKEY_COMMIT
     */
    public function __construct(private string $sourceUrl, private string $commit)
    {
    }

    public function __invoke(): JsonResponse
    {
        return new JsonResponse(['sourceUrl' => $this->sourceUrl, 'commit' => $this->commit]);
    }
}
