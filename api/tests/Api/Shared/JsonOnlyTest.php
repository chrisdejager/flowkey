<?php

declare(strict_types=1);

namespace App\Tests\Api\Shared;

use App\Tests\Api\ApiTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

/**
 * The CSRF leg of logging in: a POST under /api/ is only taken with a JSON body, which a cross-site form or a fetch
 * without a preflight cannot send (Shared\UI\JsonOnlySubscriber).
 */
final class JsonOnlyTest extends ApiTestCase
{
    private const string LABEL = '019ab0c0-0000-7000-8000-0000000000c1';

    /** @return iterable<string, array{string|null, string}> */
    public static function notJson(): iterable
    {
        yield 'text' => ['text/plain', '{"labelId":"'.self::LABEL.'","name":"Flowing"}'];
        yield 'form' => ['application/x-www-form-urlencoded', 'labelId='.self::LABEL.'&name=Flowing'];
        yield 'multipart' => ['multipart/form-data; boundary=x', "--x\r\n\r\n--x--"];
        yield 'no type' => [null, '{"labelId":"'.self::LABEL.'","name":"Flowing"}'];
    }

    #[Test]
    #[DataProvider('notJson')]
    public function a_command_without_a_json_body_is_refused_and_does_nothing(?string $type, string $body): void
    {
        $this->client->request('POST', '/api/commands/create-label', server: null === $type ? [] : ['CONTENT_TYPE' => $type], content: $body);

        self::assertResponseStatusCodeSame(415);
        self::assertSame('unsupported_media_type', $this->json()['error']);
        $this->client->request('GET', '/api/labels');
        self::assertSame([], $this->json());
    }

    #[Test]
    public function a_json_body_with_a_charset_is_taken(): void
    {
        $this->client->request('POST', '/api/commands/create-label', server: ['CONTENT_TYPE' => 'application/json; charset=utf-8'],
            content: '{"labelId":"'.self::LABEL.'","name":"Flowing"}');

        self::assertResponseStatusCodeSame(204);
    }

    #[Test]
    public function a_logout_by_a_form_is_refused_and_the_dj_stays_logged_in(): void
    {
        $this->client->request('POST', '/api/auth/logout', server: ['CONTENT_TYPE' => 'application/x-www-form-urlencoded']);

        self::assertResponseStatusCodeSame(415);
        $this->client->request('GET', '/api/me');
        self::assertResponseIsSuccessful();
    }

    #[Test]
    public function a_get_needs_no_json(): void
    {
        $this->client->request('GET', '/api/labels', server: ['CONTENT_TYPE' => 'text/plain']);

        self::assertResponseIsSuccessful();
    }
}
