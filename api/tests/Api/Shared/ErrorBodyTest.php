<?php

declare(strict_types=1);

namespace App\Tests\Api\Shared;

use App\Tests\Api\ApiTestCase;
use PHPUnit\Framework\Attributes\Test;

/**
 * Every API error is JSON with an error code and the request id, which is also in the X-Request-Id header and in
 * every log line of that request (docs/debugging.md).
 */
final class ErrorBodyTest extends ApiTestCase
{
    #[Test]
    public function error_body_and_header_carry_the_request_id(): void
    {
        $this->client->request('GET', '/api/does-not-exist', server: ['HTTP_X_REQUEST_ID' => 'abc-123']);

        self::assertResponseStatusCodeSame(404);
        self::assertSame(['error' => 'not_found', 'requestId' => 'abc-123'], $this->json());
        self::assertResponseHeaderSame('X-Request-Id', 'abc-123');
    }

    #[Test]
    public function a_wrong_method_is_not_allowed(): void
    {
        $this->client->request('POST', '/api/playlists');

        self::assertResponseStatusCodeSame(405);
        self::assertSame('method_not_allowed', $this->json()['error']);
    }
}
