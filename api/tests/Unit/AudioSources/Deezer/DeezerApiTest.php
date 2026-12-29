<?php

declare(strict_types=1);

namespace App\Tests\Unit\AudioSources\Deezer;

use App\AudioSources\Deezer\DeezerApi;
use App\AudioSources\Deezer\DeezerTrack;
use App\AudioSources\Deezer\DeezerUnavailable;
use App\Shared\Infrastructure\CallPacer;
use App\Tests\Support\SleepingClock;
use Monolog\Handler\TestHandler;
use Monolog\Logger;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class DeezerApiTest extends TestCase
{
    private const string PREVIEW = 'https://cdnt-preview.dzcdn.net/api/1/1/a/b/c/0/abc.mp3?hdnea=exp=1767000000~hmac=x';

    #[Test]
    public function a_track_is_found_by_its_isrc_with_its_preview(): void
    {
        $urls = [];
        $api = self::api(static function (string $method, string $url, array $options) use (&$urls): MockResponse {
            $urls[] = $method.' '.$url;
            self::assertSame(10.0, $options['timeout'] ?? null, 'a Deezer that hangs does not hold the step');

            return self::json(['id' => 3135556, 'title' => 'Harder, Better, Faster, Stronger', 'preview' => self::PREVIEW]);
        });

        $track = $api->byIsrc('gbduw0000059');

        self::assertEquals(new DeezerTrack(3135556, self::PREVIEW), $track);
        self::assertSame(['GET https://api.deezer.com/track/isrc:GBDUW0000059'], $urls, 'Deezer knows ISRCs in capitals');
    }

    #[Test]
    public function an_isrc_deezer_does_not_know_or_a_track_without_a_preview_is_no_track(): void
    {
        $api = self::api([
            self::json(['error' => ['type' => 'DataException', 'message' => 'no data', 'code' => 800]]),
            self::json(['id' => 1, 'preview' => '']),
            self::json(['id' => 2]),
        ]);

        self::assertNull($api->byIsrc('NLA000000001'));
        self::assertNull($api->byIsrc('NLA000000002'));
        self::assertNull($api->byIsrc('NLA000000003'));
    }

    /** @return iterable<string, array{string}> */
    public static function isrcsWrittenOtherwise(): iterable
    {
        yield 'with hyphens' => ['GB-DUW-00-00059'];
        yield 'padded' => [' gbduw0000059 '];
        yield 'in groups' => ['GB DUW 00 00059'];
    }

    #[Test]
    #[DataProvider('isrcsWrittenOtherwise')]
    public function an_isrc_with_separators_or_blanks_is_asked_without_them(string $isrc): void
    {
        $urls = [];
        $api = self::api(static function (string $method, string $url) use (&$urls): MockResponse {
            $urls[] = $url;

            return self::json(['id' => 3135556, 'preview' => self::PREVIEW]);
        });

        self::assertNotNull($api->byIsrc($isrc));
        self::assertSame(['https://api.deezer.com/track/isrc:GBDUW0000059'], $urls);
    }

    /** @return iterable<string, array{string}> */
    public static function noIsrcs(): iterable
    {
        yield 'blank (Deezer answers 403)' => ['  '];
        yield 'with a slash (Deezer answers 404)' => ['GBDUW000005/'];
        yield 'too short' => ['GBDUW000005'];
        yield 'too long' => ['GBDUW00000591'];
    }

    #[Test]
    #[DataProvider('noIsrcs')]
    public function an_isrc_that_is_none_is_no_track_and_not_asked(string $isrc): void
    {
        self::assertNull(self::api([])->byIsrc($isrc), 'Deezer would refuse the URL, and the lookup would wait on this one track for ever');
    }

    #[Test]
    public function a_track_without_a_preview_cannot_be_made(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new DeezerTrack(1, '');
    }

    #[Test]
    public function the_preview_is_fetched_as_bytes(): void
    {
        $urls = [];
        $api = self::api(static function (string $method, string $url, array $options) use (&$urls): MockResponse {
            $urls[] = $method.' '.$url;
            self::assertSame(10.0, $options['timeout'] ?? null);
            $buffer = $options['buffer'] ?? null;
            self::assertIsResource($buffer, 'the preview is buffered in memory, never in a file (door 12)');
            self::assertSame('php://memory', stream_get_meta_data($buffer)['uri'] ?? null);

            return new MockResponse("ID3\x04mp3 bytes", ['response_headers' => ['content-type' => 'audio/mpeg']]);
        });

        self::assertSame("ID3\x04mp3 bytes", $api->preview(new DeezerTrack(1, self::PREVIEW)));
        self::assertSame(['GET '.self::PREVIEW], $urls);
    }

    /** @return iterable<string, array{MockResponse}> */
    public static function refusals(): iterable
    {
        yield 'too many requests' => [new MockResponse('{"error":"slow down"}', ['http_code' => 429, 'response_headers' => ['retry-after' => '5']])];
        yield 'quota as an error object' => [self::json(['error' => ['type' => 'Exception', 'message' => 'Quota limit exceeded', 'code' => 4]])];
        yield 'a server error' => [new MockResponse('{"error":"oops"}', ['http_code' => 503])];
        yield 'an answer that is not json' => [new MockResponse('<html>maintenance</html>')];
        yield 'a track without an id' => [self::json(['preview' => self::PREVIEW])];
    }

    #[Test]
    #[DataProvider('refusals')]
    public function a_refusal_is_logged_whole_and_makes_deezer_unavailable(MockResponse $response): void
    {
        $log = new TestHandler();
        $api = self::api([$response], log: $log);

        try {
            $api->byIsrc('GBDUW0000059');
            self::fail('Deezer refused');
        } catch (DeezerUnavailable) {
        }

        self::assertCount(1, $log->getRecords());
        $record = $log->getRecords()[0];
        self::assertSame('deezer.refused', $record->message);
        self::assertSame('https://api.deezer.com/track/isrc:GBDUW0000059', $record->context['url']);
        self::assertSame($response->getInfo('http_code'), $record->context['status']);
        self::assertIsArray($record->context['headers']);
        self::assertNotSame('', $record->context['body'], 'what Deezer sent, to see how it blocks');
    }

    #[Test]
    public function the_headers_of_a_refusal_are_logged(): void
    {
        $log = new TestHandler();
        $api = self::api([new MockResponse('{}', ['http_code' => 429, 'response_headers' => ['retry-after' => '5']])], log: $log);

        try {
            $api->byIsrc('GBDUW0000059');
        } catch (DeezerUnavailable) {
        }

        $headers = $log->getRecords()[0]->context['headers'];
        self::assertIsArray($headers);
        self::assertSame(['5'], $headers['retry-after'] ?? null);
        self::assertSame('{}', $log->getRecords()[0]->context['body']);
    }

    /** @return iterable<string, array{MockResponse, bool, string}> */
    public static function retryMoments(): iterable
    {
        $quota = json_encode(['error' => ['message' => 'Quota limit exceeded', 'code' => 4]], \JSON_THROW_ON_ERROR);
        yield 'too many requests, with a wait' => [new MockResponse('', ['http_code' => 429, 'response_headers' => ['retry-after' => '300']]), true, '12:05:00'];
        yield 'too many requests, with a moment' => [new MockResponse('', ['http_code' => 429, 'response_headers' => ['retry-after' => 'Tue, 29 Dec 2026 12:30:00 GMT']]), true, '12:30:00'];
        yield 'too many requests, no wait named' => [new MockResponse('', ['http_code' => 429]), true, '12:01:00'];
        yield 'quota as an error object' => [new MockResponse($quota), true, '12:01:00'];
        yield 'quota with a wait' => [new MockResponse($quota, ['response_headers' => ['retry-after' => '5']]), true, '12:00:05'];
        yield 'refused by status 499' => [new MockResponse('', ['http_code' => 499]), true, '12:01:00'];
        yield 'a server error' => [new MockResponse('', ['http_code' => 500]), false, '12:01:00'];
        yield 'maintenance, with a wait' => [new MockResponse('', ['http_code' => 503, 'response_headers' => ['retry-after' => '900']]), false, '12:15:00'];
        yield 'no answer' => [new MockResponse('', ['error' => 'Operation timed out']), false, '12:01:00'];
    }

    #[Test]
    #[DataProvider('retryMoments')]
    public function an_unavailable_deezer_says_until_when_and_whether_it_is_busy_or_down(MockResponse $response, bool $busy, string $retryAt): void
    {
        try {
            self::api([$response])->byIsrc('GBDUW0000059');
            self::fail('Deezer is unavailable');
        } catch (DeezerUnavailable $unavailable) {
            self::assertSame($busy, $unavailable->busy);
            self::assertSame('2026-12-29 '.$retryAt, $unavailable->retryAt->format('Y-m-d H:i:s'));
        }
    }

    /** @return iterable<string, array{int}> */
    public static function previewsRefusedForThisTrack(): iterable
    {
        yield 'a bad request' => [400];
        yield 'forbidden' => [403];
        yield 'not found' => [404];
        yield 'gone' => [410];
    }

    #[Test]
    #[DataProvider('previewsRefusedForThisTrack')]
    public function a_preview_refused_for_this_track_is_no_preview_and_logged_whole(int $status): void
    {
        $log = new TestHandler();
        $api = self::api([new MockResponse('<Error>AccessDenied</Error>', ['http_code' => $status])], log: $log);

        self::assertNull($api->preview(new DeezerTrack(1, self::PREVIEW)), 'one track\'s preview, not Deezer being down');

        $record = $log->getRecords()[0];
        self::assertSame(['deezer.refused', self::PREVIEW, $status, '<Error>AccessDenied</Error>'],
            [$record->message, $record->context['url'], $record->context['status'], $record->context['body']]);
    }

    /** @return iterable<string, array{int}> */
    public static function previewsRefusedForNow(): iterable
    {
        yield 'too many requests' => [429];
        yield 'a server error' => [500];
        yield 'unavailable' => [503];
    }

    #[Test]
    #[DataProvider('previewsRefusedForNow')]
    public function a_preview_refused_for_now_makes_deezer_unavailable(int $status): void
    {
        $api = self::api([new MockResponse('busy', ['http_code' => $status])]);

        $this->expectException(DeezerUnavailable::class);
        $api->preview(new DeezerTrack(1, self::PREVIEW));
    }

    #[Test]
    public function audio_in_a_refusal_is_left_out_of_its_log_line(): void
    {
        $log = new TestHandler();
        $api = self::api([new MockResponse('mp3 bytes', ['http_code' => 404, 'response_headers' => ['content-type' => 'audio/mpeg']])], log: $log);

        $api->preview(new DeezerTrack(1, self::PREVIEW));

        self::assertSame('(audio/mpeg, 9 bytes, left out)', $log->getRecords()[0]->context['body']);
    }

    #[Test]
    public function no_answer_makes_deezer_unavailable(): void
    {
        $api = self::api([new MockResponse('', ['error' => 'Operation timed out']), new MockResponse('', ['error' => 'Connection reset'])]);

        try {
            $api->byIsrc('GBDUW0000059');
            self::fail('Deezer did not answer');
        } catch (DeezerUnavailable $unavailable) {
            self::assertStringContainsString('Operation timed out', $unavailable->getMessage());
        }
        $this->expectException(DeezerUnavailable::class);
        $api->preview(new DeezerTrack(1, self::PREVIEW));
    }

    #[Test]
    public function calls_keep_the_pacer_s_interval(): void
    {
        $clock = new SleepingClock('2026-12-29 12:00:00');
        $api = new DeezerApi(new MockHttpClient([self::json(['id' => 1, 'preview' => self::PREVIEW]), new MockResponse('mp3')]),
            new CallPacer($clock, 200), $clock, new Logger('test'));

        $track = $api->byIsrc('GBDUW0000059');
        self::assertNotNull($track);
        $api->preview($track);

        self::assertCount(1, $clock->slept, 'two calls per track, 200 ms apart: half of what Deezer allows');
        self::assertEqualsWithDelta(0.2, $clock->slept[0], 0.001);
    }

    /** @param array<string, mixed> $body */
    private static function json(array $body): MockResponse
    {
        return new MockResponse(json_encode($body, \JSON_THROW_ON_ERROR), ['response_headers' => ['content-type' => 'application/json']]);
    }

    /** @param callable|list<MockResponse> $responses */
    private static function api(callable|array $responses, ?TestHandler $log = null): DeezerApi
    {
        $clock = new SleepingClock('2026-12-29 12:00:00');

        return new DeezerApi(new MockHttpClient($responses), new CallPacer($clock, 0), $clock,
            new Logger('test', [$log ?? new TestHandler()]));
    }
}
