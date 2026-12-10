<?php

declare(strict_types=1);

namespace App\Tests\Api;

use App\Library\Application\Command\RefreshIndex;
use App\Library\Infrastructure\Fake\ExportifyImporter;
use App\Library\Infrastructure\Fake\FakeSourceStore;
use App\Shared\Application\CommandBus;
use App\Tests\Support\Database;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * API tests: real requests through the Symfony kernel and container (APP_ENV=test, the test database, the fake
 * source on its in-memory store), without nginx. Every test starts with an empty index.
 */
abstract class ApiTestCase extends WebTestCase
{
    protected KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        Database::empty($this->service(Connection::class));
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $id
     *
     * @return T
     */
    protected function service(string $id): object
    {
        $service = static::getContainer()->get($id);
        self::assertInstanceOf($id, $service);

        return $service;
    }

    /** The fictional Exportify sample in the fake source, indexed by refresh-index as `make fixtures` does. */
    protected function givenTheSample(): void
    {
        $this->service(FakeSourceStore::class)->save(new ExportifyImporter()->import(__DIR__.'/../../../fixtures/exportify-sample'));
        $this->service(CommandBus::class)->dispatch(new RefreshIndex());
    }

    protected function playlistId(string $name): string
    {
        $id = $this->service(Connection::class)->fetchOne('SELECT id FROM playlist WHERE name = :name', ['name' => $name]);
        self::assertIsString($id, $name);

        return $id;
    }

    /** Our id of the recording with this title (unique in the sample), as the API hands it out with an item or a match. */
    protected function recordingId(string $title): string
    {
        $id = $this->service(Connection::class)->fetchOne('SELECT id FROM recording WHERE title = :title', ['title' => $title]);
        self::assertIsString($id, $title);

        return $id;
    }

    /** @return array<mixed> */
    protected function json(): array
    {
        $body = json_decode((string) $this->client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($body);

        return $body;
    }
}
