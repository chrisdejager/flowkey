<?php

declare(strict_types=1);

namespace App\Tests\Api\Shared;

use App\Tests\Api\ApiTestCase;
use PHPUnit\Framework\Attributes\Test;

/** GET /api/about: where the source of the running version is (AGPL section 13), for the footer on every screen. */
final class AboutTest extends ApiTestCase
{
    #[Test]
    public function without_a_session_it_names_the_repository_and_a_local_build(): void
    {
        $this->logOut();

        $this->client->request('GET', '/api/about');

        self::assertResponseIsSuccessful();
        self::assertSame(['sourceUrl' => 'https://github.com/chrisdejager/flowkey', 'commit' => 'local'], $this->json());
    }

    /** A deploy passes its commit (FLOWKEY_COMMIT); a self-hoster's fork names its own repository (FLOWKEY_SOURCE_URL). */
    #[Test]
    public function a_deploy_names_its_commit_and_repository(): void
    {
        $before = ['FLOWKEY_COMMIT' => $_ENV['FLOWKEY_COMMIT'] ?? null, 'FLOWKEY_SOURCE_URL' => $_ENV['FLOWKEY_SOURCE_URL'] ?? null];
        $_ENV['FLOWKEY_COMMIT'] = '3f9c2e1';
        $_ENV['FLOWKEY_SOURCE_URL'] = 'https://example.org/someone/flowkey-fork';
        try {
            self::ensureKernelShutdown();
            $this->client = static::createClient();

            $this->client->request('GET', '/api/about');

            self::assertResponseIsSuccessful();
            self::assertSame(['sourceUrl' => 'https://example.org/someone/flowkey-fork', 'commit' => '3f9c2e1'], $this->json());
        } finally {
            foreach ($before as $name => $value) {
                $_ENV[$name] = $value;
            }
            self::ensureKernelShutdown();
        }
    }
}
