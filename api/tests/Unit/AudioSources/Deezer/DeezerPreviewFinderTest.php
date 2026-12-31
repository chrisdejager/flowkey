<?php

declare(strict_types=1);

namespace App\Tests\Unit\AudioSources\Deezer;

use App\AudioSources\Deezer\DeezerApi;
use App\AudioSources\Deezer\DeezerPreviewFinder;
use App\AudioSources\Deezer\DeezerUnavailable;
use App\Library\Application\Port\RecordingLookup;
use App\Library\Domain\RecordingId;
use App\Library\Domain\Source;
use App\Library\Domain\TrackReference;
use App\Shared\Infrastructure\CallPacer;
use App\Tests\Support\SleepingClock;
use Monolog\Handler\TestHandler;
use Monolog\Logger;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class DeezerPreviewFinderTest extends TestCase
{
    private const string ID = '0195f3a0-0000-7000-8000-000000000001';
    private const string NO_DATA = '{"error": {"type": "DataException", "message": "no data", "code": 800}}';

    #[Test]
    public function a_track_deezer_knows_by_its_isrc_is_taken_without_a_search(): void
    {
        $http = new MockHttpClient([new MockResponse('{"id": 11, "preview": "https://cdn/11.mp3", "duration": 999, "artist": {"name": "Someone else"}}')]);

        self::assertSame(11, self::finder($http)->find(self::recording())?->id, 'an ISRC names the recording: nothing to compare');
        self::assertSame(1, $http->getRequestsCount());
    }

    /** @return iterable<string, array{?string, list<string>}> ISRC, Deezer's answers before the search */
    public static function notByIsrc(): iterable
    {
        yield 'no ISRC' => [null, []];
        yield 'a code that is no ISRC, which is not asked' => ['GBDUW000005/', []];
        yield 'an ISRC Deezer does not know' => ['NLA000000001', [self::NO_DATA]];
        yield 'an ISRC Deezer has no preview for' => ['NLA000000001', ['{"id": 11, "preview": ""}']];
    }

    /** @param list<string> $answers */
    #[Test]
    #[DataProvider('notByIsrc')]
    public function a_track_not_on_deezer_by_isrc_is_found_by_artist_and_title(?string $isrc, array $answers): void
    {
        $log = new TestHandler();
        $http = self::http([...$answers, self::hits([21, 'Ilse Dun', 200])]);

        self::assertSame(21, self::finder($http, $log)->find(self::recording($isrc))?->id);
        self::assertSame(\count($answers) + 1, $http->getRequestsCount());
        self::assertSame(['deezer_preview.searched', ['recording' => self::ID, 'artist' => 'Ilse Dun', 'title' => 'Copper', 'duration_ms' => 200000, 'hits' => 1, 'matched' => 21, 'matched_title' => 'Copper']],
            [$log->getRecords()[0]->message, $log->getRecords()[0]->context]);
    }

    /** @return iterable<string, array{list<array{0: int, 1: string, 2: int, 3?: string}>, ?int}> hits (id, artist, seconds, title when not Copper), the one taken; ours is Copper by Ilse Dun and Kay, 200 s */
    public static function searches(): iterable
    {
        yield 'nothing' => [[], null];
        yield 'the spike\'s wrong match: another track by the same artist' => [[[1, 'Ilse Dun', 247, 'Morning Tide']], null];
        yield 'another track by the same artist, as long' => [[[1, 'Ilse Dun', 202, 'Morning Tide']], null];
        yield 'another artist with a track as long' => [[[1, 'Ilse Dunn', 200]], null];
        yield 'an artist whose name holds ours' => [[[1, 'Ilse Dun Tribute', 200]], null];
        yield 'our second artist' => [[[1, 'Kay', 200]], 1];
        yield 'accents and case ignored' => [[[1, 'ILSÉ DÜN', 200]], 1];
        yield '3 s longer' => [[[1, 'Ilse Dun', 203]], 1];
        yield '3 s shorter' => [[[1, 'Ilse Dun', 197]], 1];
        yield '4 s longer' => [[[1, 'Ilse Dun', 204]], null];
        yield '4 s shorter' => [[[1, 'Ilse Dun', 196]], null];
        yield 'of several the closest in duration' => [[[1, 'Ilse Dun', 380], [2, 'Someone else', 200], [3, 'Ilse Dun', 202], [4, 'Ilse Dun', 199], [5, 'Kay', 203]], 4];
        yield 'of several as close the first in Deezer\'s order' => [[[1, 'Ilse Dun', 203], [2, 'Ilse Dun', 199], [3, 'Kay', 201], [4, 'Ilse Dun', 201]], 2];
    }

    /** @param list<array{0: int, 1: string, 2: int, 3?: string}> $hits */
    #[Test]
    #[DataProvider('searches')]
    public function a_hit_counts_only_with_one_of_our_artists_our_title_and_a_duration_within_three_seconds(array $hits, ?int $taken): void
    {
        $log = new TestHandler();

        $track = self::finder(self::http([self::hits(...$hits)]), $log)->find(self::recording(null));

        self::assertSame($taken, $track?->id);
        self::assertSame([\count($hits), $taken], [$log->getRecords()[0]->context['hits'], $log->getRecords()[0]->context['matched']]);
    }

    /** @return iterable<string, array{string, string, bool}> our title, Deezer's, whether they are the same track's */
    public static function titles(): iterable
    {
        yield 'a version after a dash or in brackets' => ['Copper - Extended Mix', 'Copper (Extended Mix)', true];
        yield 'a version on one side only' => ['Copper', 'Copper [Live]', true];
        yield 'a longer dash' => ["Copper \u{2013} Live", 'Copper', true];
        yield 'a guest on one side only' => ['Copper feat. Kay', 'Copper', true];
        yield 'a guest, spelled in two ways' => ['Copper ft. Kay', 'Copper featuring Kay (Live)', true];
        yield 'accents, case and blanks' => ['  ÓLAFUR\'S   Copper', "Olafur\u{2019}s\u{00A0}copper", true];
        yield 'known limit: another remix' => ['Copper (Kay Remix)', 'Copper (Mira Remix)', true];
        yield 'only a version, compared whole' => ['(Intro)', '(INTRO)', true];
        yield 'only a version, and another one' => ['(Intro)', '(Outro)', false];
        yield 'another title' => ['Copper', 'Silver', false];
        yield 'a longer title' => ['Copper', 'Copper Sky', false];
        yield 'a dash inside a word is no version' => ['Copper-Sky', 'Copper', false];
        yield 'a word that starts as a guest is none' => ['Copper Feather', 'Copper', false];
        yield 'nothing to compare' => ["\u{301}", "\u{301}", false];
    }

    #[Test]
    #[DataProvider('titles')]
    public function a_hit_counts_only_with_our_title_without_what_a_version_adds(string $ours, string $deezers, bool $same): void
    {
        $track = self::finder(self::http([self::hits([1, 'Ilse Dun', 200, $deezers])]))->find(self::recording(null, title: $ours));

        self::assertSame($same ? 1 : null, $track?->id);
    }

    #[Test]
    public function the_duration_is_compared_to_the_millisecond(): void
    {
        $three = self::hits([1, 'Ilse Dun', 203]);

        self::assertNull(self::finder(self::http([$three]))->find(self::recording(null, durationMs: 199_999)));
        self::assertNotNull(self::finder(self::http([$three]))->find(self::recording(null, durationMs: 200_001)));
    }

    /** @return iterable<string, array{string, string}> our artist, Deezer's spelling */
    public static function spellings(): iterable
    {
        yield 'our accents' => ['RÜFÜS DU SOL', 'Rufus Du Sol'];
        yield 'letters that are no accented ones' => ['Møme', 'MOME'];
        yield 'an accent as its own character' => ["Beyonce\u{301}", 'Beyoncé'];
        yield 'another alphabet, by case only' => ['Ёлка', 'ЁЛКА'];
    }

    #[Test]
    #[DataProvider('spellings')]
    public function an_artist_matches_in_either_spelling(string $ours, string $deezers): void
    {
        self::assertNotNull(self::finder(self::http([self::hits([1, $deezers, 200])]))->find(self::recording(null, artists: [$ours])));
    }

    #[Test]
    public function a_hit_without_an_artist_a_duration_or_a_title_never_matches(): void
    {
        $hits = '{"data": [{"id": 1, "preview": "https://cdn/1.mp3", "title": "Copper", "duration": 200},
            {"id": 2, "preview": "https://cdn/2.mp3", "title": "Copper", "artist": {"name": "Ilse Dun"}},
            {"id": 3, "preview": "https://cdn/3.mp3", "duration": 200, "artist": {"name": "Ilse Dun"}}]}';

        self::assertNull(self::finder(self::http([$hits]))->find(self::recording(null)));
        self::assertNull(self::finder(self::http([$hits]))->find(self::recording(null, durationMs: 0)));
    }

    #[Test]
    public function without_an_artist_or_a_title_nothing_is_searched(): void
    {
        $http = self::http([]);

        self::assertNull(self::finder($http)->find(self::recording(null, artists: [])));
        self::assertNull(self::finder($http)->find(self::recording(null, artists: [''])));
        self::assertNull(self::finder($http)->find(self::recording(null, title: '""')));
        self::assertSame(0, $http->getRequestsCount());
    }

    #[Test]
    public function a_name_with_nothing_to_compare_never_matches(): void
    {
        foreach (["\u{301}", ' ', ''] as $nothing) {
            $recording = self::recording(null, artists: ['Ilse Dun', $nothing]);

            self::assertNull(self::finder(self::http([self::hits([1, "\u{301}", 200], [2, '', 200], [3, ' ', 200])]))->find($recording));
        }
        self::assertNotNull(self::finder(self::http([self::hits([1, '0', 200])]))->find(self::recording(null, artists: ['0'])), 'a name all the same');
    }

    #[Test]
    public function a_search_deezer_rejects_is_a_miss(): void
    {
        self::assertNull(self::finder(self::http(['{"error": {"message": "invalid query", "code": 600}}']))->find(self::recording(null)));
    }

    #[Test]
    public function a_deezer_that_refuses_the_search_is_unavailable_not_a_miss(): void
    {
        $this->expectException(DeezerUnavailable::class);
        self::finder(self::http([self::NO_DATA, '{"error": {"message": "Quota limit exceeded", "code": 4}}']))->find(self::recording());
    }

    /** @param array{0: int, 1: string, 2: int, 3?: string} ...$hits id, artist, duration in seconds, title */
    private static function hits(array ...$hits): string
    {
        return json_encode(['data' => array_map(static fn (array $hit): array => ['id' => $hit[0], 'title' => $hit[3] ?? 'Copper', 'duration' => $hit[2],
            'preview' => 'https://cdn/'.$hit[0].'.mp3', 'artist' => ['id' => 5, 'name' => $hit[1]]], array_values($hits)), 'total' => \count($hits)], \JSON_THROW_ON_ERROR);
    }

    /** @param list<string> $answers */
    private static function http(array $answers): MockHttpClient
    {
        return new MockHttpClient(array_map(static fn (string $answer): MockResponse => new MockResponse($answer), $answers));
    }

    /** @param list<string> $artists */
    private static function recording(?string $isrc = 'NLA000000001', string $title = 'Copper', array $artists = ['Ilse Dun', 'Kay'], int $durationMs = 200_000): RecordingLookup
    {
        return new RecordingLookup(RecordingId::fromString(self::ID), new TrackReference(Source::Spotify, 'sp-1'), $isrc, $title, $artists, $durationMs);
    }

    private static function finder(MockHttpClient $http, ?TestHandler $log = null): DeezerPreviewFinder
    {
        $logger = new Logger('test', [$log ?? new TestHandler()]);

        $clock = new SleepingClock('2026-12-29 12:00:00');

        return new DeezerPreviewFinder(new DeezerApi($http, new CallPacer($clock, 0), $clock, $logger), $logger);
    }
}
