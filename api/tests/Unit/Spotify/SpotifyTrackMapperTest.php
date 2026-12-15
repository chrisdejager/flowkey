<?php

declare(strict_types=1);

namespace App\Tests\Unit\Spotify;

use App\Library\Domain\ReleasePrecision;
use App\Library\Domain\Source;
use App\Spotify\SpotifyTrackMapper;
use App\Spotify\UnexpectedSpotifyAnswer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class SpotifyTrackMapperTest extends TestCase
{
    #[Test]
    public function a_playlist_entry_holds_its_track_under_item(): void
    {
        $track = SpotifyTrackMapper::sourceTrack(['added_at' => '2025-03-01T20:15:00Z', 'is_local' => false, 'item' => self::track()], SpotifyTrackMapper::PLAYLIST_ENTRY);

        self::assertNotNull($track);
        self::assertSame(Source::Spotify, $track->reference->source);
        self::assertSame('4uLU6hMCjMI75M1A2tKUQC', $track->reference->externalId);
        self::assertSame('Slow Morning River', $track->title);
        self::assertSame(['Ana Sol', 'The Breath Band'], $track->artists);
        self::assertSame(312000, $track->durationMs);
        self::assertSame('NLA012500001', $track->isrc);
        self::assertSame('2019-03-15', $track->released?->toSourceString());
        self::assertEquals(new \DateTimeImmutable('2025-03-01T20:15:00Z'), $track->addedAt);
    }

    #[Test]
    public function a_saved_track_holds_it_under_track(): void
    {
        $track = SpotifyTrackMapper::sourceTrack(['added_at' => '2024-01-02T03:04:05Z', 'track' => self::track()], SpotifyTrackMapper::SAVED_TRACK);

        self::assertSame('4uLU6hMCjMI75M1A2tKUQC', $track?->reference->externalId);
        self::assertNull(SpotifyTrackMapper::sourceTrack(['added_at' => '2024-01-02T03:04:05Z', 'track' => self::track()], SpotifyTrackMapper::PLAYLIST_ENTRY));
    }

    /** @return iterable<string, array{array<string, mixed>, ?string, ?ReleasePrecision}> */
    public static function releaseDates(): iterable
    {
        yield 'a day' => [['release_date' => '2019-03-15', 'release_date_precision' => 'day'], '2019-03-15', ReleasePrecision::Day];
        yield 'a month' => [['release_date' => '2019-03', 'release_date_precision' => 'month'], '2019-03', ReleasePrecision::Month];
        yield 'a year' => [['release_date' => '2019', 'release_date_precision' => 'year'], '2019', ReleasePrecision::Year];
        yield 'a full date that is a year' => [['release_date' => '2019-01-01', 'release_date_precision' => 'year'], '2019', ReleasePrecision::Year];
        yield 'no precision' => [['release_date' => '2019-03-15'], '2019-03-15', ReleasePrecision::Day];
        yield 'an unknown precision' => [['release_date' => '2019-03-15', 'release_date_precision' => 'minute'], '2019-03-15', ReleasePrecision::Day];
        yield 'an unknown year' => [['release_date' => '0000', 'release_date_precision' => 'year'], null, null];
        yield 'no release date' => [[], null, null];
    }

    /** @param array<string, mixed> $album */
    #[Test]
    #[DataProvider('releaseDates')]
    public function the_release_date_keeps_the_precision_spotify_names(array $album, ?string $expected, ?ReleasePrecision $precision): void
    {
        $track = SpotifyTrackMapper::sourceTrack(['item' => ['album' => $album] + self::track()], SpotifyTrackMapper::PLAYLIST_ENTRY);

        self::assertSame($expected, $track?->released?->toSourceString());
        self::assertSame($precision, $track?->released?->precision);
    }

    #[Test]
    public function what_spotify_does_not_know_is_none(): void
    {
        $track = SpotifyTrackMapper::sourceTrack(['added_at' => null, 'item' => ['external_ids' => [], 'album' => null] + self::track()], SpotifyTrackMapper::PLAYLIST_ENTRY);

        self::assertNotNull($track);
        self::assertNull($track->isrc);
        self::assertNull($track->released);
        self::assertNull($track->addedAt);
        self::assertNull(SpotifyTrackMapper::sourceTrack(['item' => ['external_ids' => null] + self::track()], SpotifyTrackMapper::PLAYLIST_ENTRY)?->isrc);
    }

    /** @return iterable<string, array{array<string, mixed>}> */
    public static function notATrack(): iterable
    {
        yield 'a local file' => [['is_local' => true, 'item' => ['id' => null, 'uri' => 'spotify:local:a:b:c:200'] + self::track()]];
        yield 'a local file with an id' => [['is_local' => true, 'item' => self::track()]];
        yield 'a track without an id' => [['item' => ['id' => null] + self::track()]];
        yield 'an episode' => [['item' => ['type' => 'episode'] + self::track()]];
        yield 'a track Spotify took away' => [['item' => null]];
    }

    /** @param array<string, mixed> $entry */
    #[Test]
    #[DataProvider('notATrack')]
    public function only_spotify_tracks_become_one(array $entry): void
    {
        self::assertNull(SpotifyTrackMapper::sourceTrack($entry, SpotifyTrackMapper::PLAYLIST_ENTRY));
    }

    #[Test]
    public function an_empty_title_or_artist_name_is_kept_and_an_empty_artist_entry_skipped(): void
    {
        $track = SpotifyTrackMapper::sourceTrack(['item' => ['name' => '', 'artists' => [['name' => ''], null, ['name' => 'Ana Sol']]] + self::track()], SpotifyTrackMapper::PLAYLIST_ENTRY);

        self::assertNotNull($track);
        self::assertSame('', $track->title);
        self::assertSame(['', 'Ana Sol'], $track->artists);
    }

    #[Test]
    public function a_track_without_a_name_is_an_unexpected_answer(): void
    {
        $this->expectException(UnexpectedSpotifyAnswer::class);
        $this->expectExceptionMessage('"name"');

        SpotifyTrackMapper::sourceTrack(['item' => ['name' => null] + self::track()], SpotifyTrackMapper::PLAYLIST_ENTRY);
    }

    /** @return array<string, mixed> a track as Spotify sends it, with invented names */
    private static function track(): array
    {
        return [
            'type' => 'track',
            'id' => '4uLU6hMCjMI75M1A2tKUQC',
            'uri' => 'spotify:track:4uLU6hMCjMI75M1A2tKUQC',
            'name' => 'Slow Morning River',
            'artists' => [['id' => 'a1', 'name' => 'Ana Sol'], ['id' => 'a2', 'name' => 'The Breath Band']],
            'duration_ms' => 312000,
            'external_ids' => ['isrc' => 'NLA012500001'],
            'album' => ['name' => 'Rivers', 'release_date' => '2019-03-15', 'release_date_precision' => 'day'],
        ];
    }
}
