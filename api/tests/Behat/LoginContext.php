<?php

declare(strict_types=1);

namespace App\Tests\Behat;

use App\Library\Infrastructure\Fake\ExportifyImporter;
use App\Library\Infrastructure\Fake\FakeSourceStore;
use App\Tests\Support\Database;
use App\Tests\Support\Worker;
use Behat\Behat\Context\Context;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Assert;
use Psr\Container\ContainerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\HttpKernel\KernelInterface;

/**
 * US1 on the fake identity provider, in the DJ's browser's steps: the login screen, the source's login page (the fake
 * sends the DJ straight back), and the worker reading their library in the background.
 */
final class LoginContext implements Context
{
    private KernelBrowser $browser;
    /** @var list<array<string, mixed>> the library reads right after the login, before the worker ran */
    private array $readsAtLogin = [];

    public function __construct(
        KernelInterface $kernel,
        private readonly ContainerInterface $container,
        private readonly FakeSourceStore $source,
        private readonly Connection $connection,
    ) {
        $this->browser = new KernelBrowser($kernel);
        $this->browser->disableReboot();
    }

    #[Given('I am not logged in')]
    public function iAmNotLoggedIn(): void
    {
        Database::empty($this->connection);
        $this->source->save(new ExportifyImporter()->import(__DIR__.'/../../../fixtures/exportify-sample'));

        $this->browser->request('GET', '/api/me');
        Assert::assertSame(401, $this->browser->getResponse()->getStatusCode(), 'the web shows the login screen');
    }

    #[When('I log in with Spotify and grant access')]
    public function iLogIn(): void
    {
        $this->browser->request('GET', '/api/auth/login');
        $this->browser->followRedirect(); // the fake identity provider: straight back to the callback
        Assert::assertSame('/', $this->browser->getResponse()->headers->get('Location'));
        $this->readsAtLogin = $this->connection->fetchAllAssociative('SELECT trigger, state FROM sync_run');

        // The worker, which reads in the background meanwhile.
        Worker::run($this->container);
    }

    #[Then('I see my playlists')]
    public function iSeeMyPlaylists(): void
    {
        $this->browser->request('GET', '/api/me');
        $me = $this->json();
        Assert::assertSame(['name' => 'Test DJ', 'testData' => true, 'demo' => false], $me);

        $this->browser->request('GET', '/api/playlists');
        $page = $this->json();
        Assert::assertArrayHasKey('total', $page);
        Assert::assertArrayHasKey('items', $page);
        Assert::assertSame(12, $page['total']);
        Assert::assertIsArray($page['items']);
        $names = array_column($page['items'], 'name');
        Assert::assertCount(12, $names);
        Assert::assertContains('Perjantaitanssit 21.11.2026', $names);
    }

    #[Then('the initial indexing starts in the background')]
    public function theInitialIndexingStartsInTheBackground(): void
    {
        Assert::assertSame([['trigger' => 'first_login', 'state' => 'queued']], $this->readsAtLogin, 'queued by the login, not read in it');
        Assert::assertSame(['done'], $this->connection->fetchFirstColumn('SELECT state FROM sync_run'));
    }

    /** @return array<mixed> */
    private function json(): array
    {
        $body = json_decode((string) $this->browser->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);
        Assert::assertIsArray($body);

        return $body;
    }
}
