<?php

declare(strict_types=1);

namespace App\Tests\Unit\AudioSources\Analyser;

use App\AudioSources\Analyser\AnalyserClient;
use App\AudioSources\Analyser\AnalyserDown;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class AnalyserClientTest extends TestCase
{
    #[Test]
    public function the_audio_goes_to_the_analyser_with_an_id_of_its_own_and_comes_back_as_key_and_bpm(): void
    {
        $requests = [];
        $client = self::client(static function (string $method, string $url, array $options) use (&$requests): MockResponse {
            $headers = $options['headers'] ?? [];
            self::assertIsArray($headers);
            $ids = array_filter($headers, static fn (mixed $header): bool => \is_string($header) && str_starts_with($header, 'X-Request-Id: '));
            $requests[] = [$method, $url, $options['body'] ?? null, \is_string($id = reset($ids)) ? $id : ''];

            return new MockResponse('{"key": "8A", "bpm": 120.4}');
        });

        $features = $client->analyse('the preview bytes');

        self::assertSame('8A', $features?->key?->toString());
        self::assertSame(120.4, $features->bpm?->value);
        self::assertCount(1, $requests);
        [$method, $url, $body, $requestId] = $requests[0];
        self::assertSame(['POST', 'http://analyser:8000/analyse', 'the preview bytes'], [$method, $url, $body]);
        self::assertMatchesRegularExpression('/^X-Request-Id: [0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[0-9a-f]{4}-[0-9a-f]{12}$/', $requestId, 'its log line can be found by it');
    }

    #[Test]
    public function the_analyser_may_know_the_key_or_the_bpm_only(): void
    {
        $client = self::client([new MockResponse('{"key": null, "bpm": 98}'), new MockResponse('{"key": "11B", "bpm": null}')]);

        $bpmOnly = $client->analyse('a');
        $keyOnly = $client->analyse('b');

        self::assertNull($bpmOnly?->key);
        self::assertSame(98.0, $bpmOnly?->bpm?->value);
        self::assertSame('11B', $keyOnly?->key?->toString());
        self::assertNull($keyOnly->bpm);
    }

    #[Test]
    public function audio_the_analyser_cannot_read_is_no_analysis(): void
    {
        $client = self::client([new MockResponse('{"error": "unreadable audio"}', ['http_code' => 422])]);

        self::assertNull($client->analyse('garbage'));
    }

    /** @return iterable<string, array{MockResponse}> */
    public static function down(): iterable
    {
        yield 'a server error' => [new MockResponse('oops', ['http_code' => 500])];
        yield 'not there' => [new MockResponse('', ['http_code' => 404])];
        yield 'no answer' => [new MockResponse('', ['error' => 'Connection refused'])];
        yield 'not json' => [new MockResponse('<html>')];
        yield 'json that is no object' => [new MockResponse('120')];
        yield 'no key field' => [new MockResponse('{"bpm": 120}')];
        yield 'no bpm field' => [new MockResponse('{"key": "8A"}')];
        yield 'a key that is no string' => [new MockResponse('{"key": 8, "bpm": 120}')];
        yield 'a key that is no Camelot code' => [new MockResponse('{"key": "H", "bpm": 120}')];
        yield 'a bpm that is no number' => [new MockResponse('{"key": "8A", "bpm": "fast"}')];
        yield 'a bpm as a string' => [new MockResponse('{"key": "8A", "bpm": "120"}')];
        yield 'no content' => [new MockResponse('', ['http_code' => 204])];
        yield 'a bpm of 0' => [new MockResponse('{"key": "8A", "bpm": 0}')];
    }

    #[Test]
    #[DataProvider('down')]
    public function an_analyser_that_does_not_answer_as_agreed_is_down(MockResponse $response): void
    {
        $client = self::client([$response]);

        $this->expectException(AnalyserDown::class);
        $client->analyse('the preview bytes');
    }

    /** @param callable|list<MockResponse> $responses */
    private static function client(callable|array $responses): AnalyserClient
    {
        return new AnalyserClient(new MockHttpClient($responses), 'http://analyser:8000');
    }
}
