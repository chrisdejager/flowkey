<?php

declare(strict_types=1);

namespace App\Tests\Api\Shared;

use App\Tests\Api\ApiTestCase;
use PHPUnit\Framework\Attributes\Test;

/**
 * Every response carries a request id, so one request can be followed through browser, nginx and Symfony logs.
 */
final class RequestIdTest extends ApiTestCase
{
    private const string UUID_V7 = '/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/';

    #[Test]
    public function a_well_formed_request_id_is_kept(): void
    {
        $this->client->request('GET', '/api/playlists', server: ['HTTP_X_REQUEST_ID' => 'Abc-123']);

        self::assertResponseHeaderSame('X-Request-Id', 'Abc-123');
    }

    #[Test]
    public function a_request_without_a_request_id_gets_a_generated_one(): void
    {
        $this->client->request('GET', '/api/playlists');

        self::assertMatchesRegularExpression(self::UUID_V7, (string) $this->client->getResponse()->headers->get('X-Request-Id'));
    }

    #[Test]
    public function a_malformed_request_id_is_replaced(): void
    {
        foreach (['<script>', str_repeat('a', 65), "abc\n", ''] as $malformed) {
            $this->client->request('GET', '/api/playlists', server: ['HTTP_X_REQUEST_ID' => $malformed]);

            self::assertMatchesRegularExpression(self::UUID_V7, (string) $this->client->getResponse()->headers->get('X-Request-Id'));
        }
    }

    #[Test]
    public function the_longest_well_formed_id_is_kept(): void
    {
        $this->client->request('GET', '/api/playlists', server: ['HTTP_X_REQUEST_ID' => str_repeat('a', 64)]);

        self::assertResponseHeaderSame('X-Request-Id', str_repeat('a', 64));
    }
}
