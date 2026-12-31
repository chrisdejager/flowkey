<?php

declare(strict_types=1);

namespace App\Tests\Unit\AudioSources;

use App\AudioSources\Analyser\AnalyserClient;
use App\AudioSources\Deezer\DeezerApi;
use App\AudioSources\Deezer\DeezerPreviewFinder;
use App\AudioSources\DeezerPreviewSource;
use App\AudioSources\LookupField;
use App\AudioSources\SourceSettings;
use App\Library\Application\Port\AudioFeatures;
use App\Library\Application\Port\AudioSourceUnavailable;
use App\Library\Application\Port\RecordingLookup;
use App\Library\Domain\Bpm;
use App\Library\Domain\CamelotKey;
use App\Library\Domain\RecordingId;
use App\Library\Domain\Source;
use App\Library\Domain\TrackReference;
use App\Shared\Infrastructure\CallPacer;
use App\Tests\Support\SleepingClock;
use Monolog\Handler\TestHandler;
use Monolog\Logger;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class DeezerPreviewSourceTest extends TestCase
{
    private const string FIRST = '0195f3a0-0000-7000-8000-000000000001';
    private const string SECOND = '0195f3a0-0000-7000-8000-000000000002';
    private const string THIRD = '0195f3a0-0000-7000-8000-000000000003';
    private const string FOURTH = '0195f3a0-0000-7000-8000-000000000004';

    #[Test]
    public function it_is_the_analysis_of_the_deezer_preview_found_by_isrc_or_artist_and_title(): void
    {
        $source = self::source([], []);

        self::assertSame('deezer_preview/essentia-1', $source->name(), 'a new method or version is a new origin (one-way door 11)');
        self::assertEquals(new SourceSettings([LookupField::isrc(), LookupField::artistAndTitle()], 20), $source->settings());
    }

    #[Test]
    public function each_recording_s_preview_is_found_on_deezer_and_analysed(): void
    {
        $analysed = [];
        $deezer = [self::track(11, 'https://cdn/11.mp3'), new MockResponse('first mp3'), self::track(12, 'https://cdn/12.mp3'), new MockResponse('second mp3'),
            self::track(13, 'https://cdn/13.mp3'), new MockResponse('third mp3')];
        $answers = ['first mp3' => '{"key": "8A", "bpm": 124.1}', 'second mp3' => '{"key": "11B", "bpm": null}', 'third mp3' => '{"key": null, "bpm": 99}'];
        $ids = [];
        $analyser = static function (string $method, string $url, array $options) use (&$analysed, &$ids, $answers): MockResponse {
            self::assertIsString($options['body'] ?? null);
            $analysed[] = $options['body'];
            $ids[] = self::analysisId($options);

            return new MockResponse($answers[$options['body']]);
        };
        $log = new TestHandler();

        $answer = self::source($deezer, $analyser, $log)->lookup([self::recording(self::FIRST, 'gbduw0000059'), self::recording(self::SECOND, 'NLA000000002'),
            self::recording(self::THIRD, 'NLA000000003')]);

        self::assertEquals([
            self::FIRST => new AudioFeatures(CamelotKey::fromString('8A'), new Bpm(124.1)),
            self::SECOND => new AudioFeatures(CamelotKey::fromString('11B'), null),
            self::THIRD => new AudioFeatures(null, new Bpm(99.0)),
        ], $answer->found);
        self::assertSame([], $answer->notFound);
        self::assertSame(['first mp3', 'second mp3', 'third mp3'], $analysed, 'the bytes go to the analyser as they came, one recording at a time');
        self::assertSame([
            ['deezer_preview.analysed', ['recording' => self::FIRST, 'isrc' => 'gbduw0000059', 'deezer_track' => 11, 'analysis' => $ids[0], 'key' => '8A', 'bpm' => 124.1]],
            ['deezer_preview.analysed', ['recording' => self::SECOND, 'isrc' => 'NLA000000002', 'deezer_track' => 12, 'analysis' => $ids[1], 'key' => '11B', 'bpm' => null]],
            ['deezer_preview.analysed', ['recording' => self::THIRD, 'isrc' => 'NLA000000003', 'deezer_track' => 13, 'analysis' => $ids[2], 'key' => null, 'bpm' => 99.0]],
        ], array_map(static fn ($record): array => [$record->message, $record->context], $log->getRecords()), 'joined to the analyser\'s line by the analysis id');
        self::assertCount(3, array_unique($ids));
        self::assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[0-9a-f]{4}-[0-9a-f]{12}$/', $ids[0]);
    }

    #[Test]
    public function a_recording_without_a_preview_or_one_the_analyser_cannot_analyse_is_not_found(): void
    {
        $deezer = [
            new MockResponse('{"error": {"type": "DataException", "message": "no data", "code": 800}}'), new MockResponse('{"data": [], "total": 0}'),
            self::track(12, 'https://cdn/12.mp3'), new MockResponse('<Error>Gone</Error>', ['http_code' => 404]),
            self::track(13, 'https://cdn/13.mp3'), new MockResponse('unreadable'),
            self::track(14, 'https://cdn/14.mp3'), new MockResponse('silence'),
        ];
        $ids = [];
        $answers = [new MockResponse('{"error": "unreadable audio"}', ['http_code' => 422]), new MockResponse('{"key": null, "bpm": null}')];
        $analyser = static function (string $method, string $url, array $options) use (&$ids, &$answers): MockResponse {
            $ids[] = self::analysisId($options);

            return array_shift($answers) ?? throw new \LogicException('asked once too often');
        };
        $log = new TestHandler();

        $answer = self::source($deezer, $analyser, $log)->lookup([self::recording(self::FIRST), self::recording(self::SECOND), self::recording(self::THIRD),
            self::recording(self::FOURTH)]);

        self::assertSame([], $answer->found);
        self::assertEquals([RecordingId::fromString(self::FIRST), RecordingId::fromString(self::SECOND), RecordingId::fromString(self::THIRD),
            RecordingId::fromString(self::FOURTH)], $answer->notFound, 'one track\'s refused preview stops nothing');
        $notFound = array_values(array_filter($log->getRecords(), static fn ($record): bool => 'deezer_preview.not_found' === $record->message));
        self::assertSame([
            ['recording' => self::FIRST, 'isrc' => 'NLA000000001', 'deezer_track' => null, 'analysis' => null, 'why' => 'no preview on Deezer'],
            ['recording' => self::SECOND, 'isrc' => 'NLA000000001', 'deezer_track' => 12, 'analysis' => null, 'why' => 'Deezer refused the preview'],
            ['recording' => self::THIRD, 'isrc' => 'NLA000000001', 'deezer_track' => 13, 'analysis' => $ids[0], 'why' => 'the analyser cannot analyse the preview'],
            ['recording' => self::FOURTH, 'isrc' => 'NLA000000001', 'deezer_track' => 14, 'analysis' => $ids[1], 'why' => 'the analyser found neither key nor BPM'],
        ], array_map(static fn ($record): array => $record->context, $notFound));
    }

    #[Test]
    public function a_recording_without_an_isrc_is_found_by_artist_and_title_and_analysed(): void
    {
        $deezer = [new MockResponse('{"data": [{"id": 21, "preview": "https://cdn/21.mp3", "title": "A track", "duration": 200, "artist": {"name": "An artist"}}]}'), new MockResponse('mp3')];

        $answer = self::source($deezer, [new MockResponse('{"key": "8A", "bpm": 124.1}')])->lookup([self::recording(self::FIRST, null)]);

        self::assertEquals([self::FIRST => new AudioFeatures(CamelotKey::fromString('8A'), new Bpm(124.1))], $answer->found);
    }

    #[Test]
    public function a_deezer_that_refuses_stops_the_batch_and_keeps_what_was_answered(): void
    {
        $deezer = [self::track(11, 'https://cdn/11.mp3'), new MockResponse('mp3'),
            new MockResponse('{"error": {"message": "no data", "code": 800}}'), new MockResponse('{"data": []}'),
            new MockResponse('{"error": {"message": "Quota limit exceeded", "code": 4}}')];
        $log = new TestHandler();

        $answer = self::source($deezer, [new MockResponse('{"key": "8A", "bpm": 124.1}')], $log)
            ->lookup([self::recording(self::FIRST), self::recording(self::SECOND), self::recording(self::THIRD), self::recording(self::FOURTH)]);

        self::assertSame([self::FIRST], array_keys($answer->found));
        self::assertEquals([RecordingId::fromString(self::SECOND)], $answer->notFound, 'neither the refused recording nor the one after it');
        self::assertEquals(new AudioSourceUnavailable('deezer_preview/essentia-1', true, new \DateTimeImmutable('2026-12-29 12:01:00')), $answer->stopped);
        self::assertSame([['recording' => self::THIRD, 'isrc' => 'NLA000000001', 'why' => 'Deezer refused https://api.deezer.com/track/isrc:NLA000000001 with 200.',
            'retry_at' => '2026-12-29T12:01:00+00:00']], self::stops($log));
        self::assertTrue($log->hasWarning('deezer_preview.stopped'));
    }

    #[Test]
    public function a_search_deezer_refuses_halfway_stops_the_batch_and_marks_nothing_not_found_for_it(): void
    {
        $deezer = [self::track(11, 'https://cdn/11.mp3'), new MockResponse('mp3'),
            new MockResponse('{"data": []}'),
            new MockResponse('{"error": {"message": "no data", "code": 800}}'),
            new MockResponse('slow down', ['http_code' => 429, 'response_headers' => ['retry-after' => '300']])];
        $log = new TestHandler();

        $answer = self::source($deezer, [new MockResponse('{"key": "8A", "bpm": 124.1}')], $log)
            ->lookup([self::recording(self::FIRST), self::recording(self::SECOND, null), self::recording(self::THIRD), self::recording(self::FOURTH, null)]);

        self::assertEquals([self::FIRST => new AudioFeatures(CamelotKey::fromString('8A'), new Bpm(124.1))], $answer->found);
        self::assertEquals([RecordingId::fromString(self::SECOND)], $answer->notFound, 'its search was answered; the third\'s was refused, the fourth was not asked');
        self::assertEquals(new AudioSourceUnavailable('deezer_preview/essentia-1', true, new \DateTimeImmutable('2026-12-29 12:05:00')), $answer->stopped);
        self::assertSame([self::THIRD], array_column(self::stops($log), 'recording'));
    }

    #[Test]
    public function a_preview_deezer_does_not_give_now_stops_the_batch_too(): void
    {
        $answer = self::source([self::track(11, 'https://cdn/11.mp3'), new MockResponse('', ['error' => 'Operation timed out'])], [])->lookup([self::recording(self::FIRST)]);

        self::assertSame([[], []], [$answer->found, $answer->notFound]);
        self::assertEquals(new AudioSourceUnavailable('deezer_preview/essentia-1', false, new \DateTimeImmutable('2026-12-29 12:01:00')), $answer->stopped);
    }

    #[Test]
    public function an_analyser_that_is_down_stops_the_batch_for_a_quarter_of_an_hour(): void
    {
        $log = new TestHandler();
        $deezer = [self::track(11, 'https://cdn/11.mp3'), new MockResponse('mp3'), self::track(12, 'https://cdn/12.mp3'), new MockResponse('mp3')];

        $answer = self::source($deezer, [new MockResponse('{"key": "8A", "bpm": 124.1}'), new MockResponse('', ['error' => 'Connection refused'])], $log)
            ->lookup([self::recording(self::FIRST), self::recording(self::SECOND), self::recording(self::THIRD)]);

        self::assertSame([self::FIRST], array_keys($answer->found));
        self::assertSame([], $answer->notFound);
        self::assertEquals(new AudioSourceUnavailable('deezer_preview/essentia-1', false, new \DateTimeImmutable('2026-12-29 12:15:00')), $answer->stopped);
        $stop = self::stops($log)[0];
        self::assertSame([self::SECOND, '2026-12-29T12:15:00+00:00'], [$stop['recording'], $stop['retry_at']]);
        self::assertIsString($stop['why']);
        self::assertStringContainsString('Connection refused', $stop['why']);
    }

    #[Test]
    public function a_batch_answered_whole_did_not_stop(): void
    {
        self::assertNull(self::source([new MockResponse('{"data": []}')], [])->lookup([self::recording(self::FIRST, null)])->stopped);
    }

    /** @return list<array<array-key, mixed>> */
    private static function stops(TestHandler $log): array
    {
        return array_values(array_map(static fn ($record): array => $record->context,
            array_filter($log->getRecords(), static fn ($record): bool => 'deezer_preview.stopped' === $record->message)));
    }

    /** @param array<mixed> $options */
    private static function analysisId(array $options): string
    {
        $headers = $options['headers'] ?? [];
        self::assertIsArray($headers);
        foreach ($headers as $header) {
            if (\is_string($header) && str_starts_with($header, 'X-Request-Id: ')) {
                return substr($header, \strlen('X-Request-Id: '));
            }
        }
        self::fail('no X-Request-Id');
    }

    private static function track(int $id, string $preview): MockResponse
    {
        return new MockResponse(json_encode(['id' => $id, 'preview' => $preview], \JSON_THROW_ON_ERROR));
    }

    private static function recording(string $id, ?string $isrc = 'NLA000000001'): RecordingLookup
    {
        return new RecordingLookup(RecordingId::fromString($id), new TrackReference(Source::Spotify, 'sp-'.substr($id, -1)), $isrc, 'A track', ['An artist'], 200_000);
    }

    /**
     * @param callable|list<MockResponse> $deezer
     * @param callable|list<MockResponse> $analyser
     */
    private static function source(callable|array $deezer, callable|array $analyser, ?TestHandler $log = null): DeezerPreviewSource
    {
        $logger = new Logger('test', [$log ?? new TestHandler()]);
        $clock = new SleepingClock('2026-12-29 12:00:00');
        $api = new DeezerApi(new MockHttpClient($deezer), new CallPacer($clock, 0), $clock, $logger);

        return new DeezerPreviewSource(
            new DeezerPreviewFinder($api, $logger),
            $api,
            new AnalyserClient(new MockHttpClient($analyser), 'http://analyser:8000'),
            $clock,
            $logger,
        );
    }
}
