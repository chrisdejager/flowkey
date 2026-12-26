<?php

declare(strict_types=1);

namespace App\Tests\Unit\Spotify;

use App\Playback\Application\Port\NoActiveDevice;
use App\Playback\Domain\NowPlaying;
use App\Playback\Domain\PlayingItem;
use App\Playback\Domain\PlaylistContext;
use App\Playback\Domain\PositionMs;
use App\Playback\Domain\TrackReference;
use App\Shared\Application\SourceBusy;
use App\Spotify\SpotifyPlayer;
use App\Spotify\SpotifyRefused;
use App\Tests\Support\SpotifyTesting;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\Response\MockResponse;

final class SpotifyPlayerTest extends TestCase
{
    private const string TRACK = '4uLU6hMCjMI75M1A2tKUQC';
    private const string PLAYLIST = '3cEYpjA9oz9GiPac4AsH4n';
    private const string PLAY_IN_PLAYLIST = '{"context_uri":"spotify:playlist:3cEYpjA9oz9GiPac4AsH4n","offset":{"uri":"spotify:track:4uLU6hMCjMI75M1A2tKUQC"},"position_ms":30000}';

    /** @var list<array{string, string|null}> method and url, and the body when one was sent */
    private array $calls = [];

    #[Test]
    public function a_track_in_a_playlist_plays_as_part_of_that_playlist(): void
    {
        $player = $this->player([self::accepted()]);

        $player->play(new TrackReference('spotify', self::TRACK), new PositionMs(30000), new PlaylistContext('spotify', self::PLAYLIST));

        self::assertSame([['PUT https://api.spotify.com/v1/me/player/play', self::PLAY_IN_PLAYLIST]], $this->calls);
    }

    #[Test]
    public function a_track_on_its_own_plays_by_its_uri(): void
    {
        $player = $this->player([self::accepted()]);

        $player->play(new TrackReference('spotify', self::TRACK), new PositionMs(0));

        self::assertSame([['PUT https://api.spotify.com/v1/me/player/play', '{"uris":["spotify:track:4uLU6hMCjMI75M1A2tKUQC"],"position_ms":0}']], $this->calls);
    }

    #[Test]
    public function without_an_active_device_play_wakes_her_first_device_that_takes_commands(): void
    {
        $devices = ['devices' => [
            ['id' => null, 'is_active' => false, 'is_restricted' => true, 'name' => 'Living room speaker', 'type' => 'Speaker'],
            ['id' => 'restricted-tv', 'is_active' => false, 'is_restricted' => true, 'name' => 'TV', 'type' => 'TV'],
            ['id' => 'laptop-1', 'is_active' => false, 'is_restricted' => false, 'name' => 'Her laptop', 'type' => 'Computer'],
            ['id' => 'phone-2', 'is_active' => false, 'is_restricted' => false, 'name' => 'Her phone', 'type' => 'Smartphone'],
        ]];
        $player = $this->player([self::noActiveDevice(), SpotifyTesting::json($devices), self::accepted()]);

        $player->play(new TrackReference('spotify', self::TRACK), new PositionMs(30000), new PlaylistContext('spotify', self::PLAYLIST));

        self::assertSame([
            ['PUT https://api.spotify.com/v1/me/player/play', self::PLAY_IN_PLAYLIST],
            ['GET https://api.spotify.com/v1/me/player/devices', null],
            ['PUT https://api.spotify.com/v1/me/player/play?device_id=laptop-1', self::PLAY_IN_PLAYLIST],
        ], $this->calls);
    }

    #[Test]
    public function without_any_device_that_takes_commands_play_is_no_active_device(): void
    {
        $devices = ['devices' => [['id' => 'restricted-tv', 'is_active' => false, 'is_restricted' => true, 'name' => 'TV', 'type' => 'TV']]];
        $player = $this->player([self::noActiveDevice(), SpotifyTesting::json($devices)]);

        try {
            $player->play(new TrackReference('spotify', self::TRACK), new PositionMs(0));
            self::fail('NoActiveDevice expected');
        } catch (NoActiveDevice $none) {
            self::assertInstanceOf(SpotifyRefused::class, $none->getPrevious());
        }

        self::assertCount(2, $this->calls, 'one look at her devices, no retry');
    }

    #[Test]
    public function a_device_that_does_not_wake_is_no_active_device_after_one_retry(): void
    {
        $devices = ['devices' => [['id' => 'laptop-1', 'is_active' => false, 'is_restricted' => false, 'name' => 'Her laptop', 'type' => 'Computer']]];
        $player = $this->player([self::noActiveDevice(), SpotifyTesting::json($devices), self::noActiveDevice()]);

        $this->expectException(NoActiveDevice::class);

        $player->play(new TrackReference('spotify', self::TRACK), new PositionMs(0));
    }

    #[Test]
    public function pause_sends_the_pause_command_without_a_body(): void
    {
        $player = $this->player([self::accepted()]);

        $player->pause();

        self::assertSame([['PUT https://api.spotify.com/v1/me/player/pause', null]], $this->calls);
    }

    #[Test]
    public function resume_sends_play_without_a_body_so_spotify_goes_on_in_its_own_context(): void
    {
        $player = $this->player([self::accepted()]);

        $player->resume();

        self::assertSame([['PUT https://api.spotify.com/v1/me/player/play', null]], $this->calls);
    }

    #[Test]
    public function seek_sends_the_position_in_the_query(): void
    {
        $player = $this->player([self::accepted()]);

        $player->seek(new PositionMs(90000));

        self::assertSame([['PUT https://api.spotify.com/v1/me/player/seek?position_ms=90000', null]], $this->calls);
    }

    #[Test]
    public function pause_seek_and_resume_without_an_active_device_are_no_active_device_without_waking_one(): void
    {
        $player = $this->player([self::noActiveDevice(), self::noActiveDevice(), self::noActiveDevice()]);

        foreach ([static fn () => $player->pause(), static fn () => $player->seek(new PositionMs(1)), static fn () => $player->resume()] as $command) {
            try {
                $command();
                self::fail('NoActiveDevice expected');
            } catch (NoActiveDevice) {
            }
        }

        self::assertSame([
            ['PUT https://api.spotify.com/v1/me/player/pause', null],
            ['PUT https://api.spotify.com/v1/me/player/seek?position_ms=1', null],
            ['PUT https://api.spotify.com/v1/me/player/play', null],
        ], $this->calls);
    }

    #[Test]
    public function a_404_for_another_reason_stays_a_refusal_without_waking_a_device(): void
    {
        $player = $this->player([SpotifyTesting::json(['error' => ['status' => 404, 'message' => 'Not found', 'reason' => 'UNKNOWN']], 404)]);

        try {
            $player->play(new TrackReference('spotify', self::TRACK), new PositionMs(0), new PlaylistContext('spotify', self::PLAYLIST));
            self::fail('Only NO_ACTIVE_DEVICE is no active device.');
        } catch (SpotifyRefused $refused) {
            self::assertSame('UNKNOWN', $refused->reason);
        }
        self::assertCount(1, $this->calls);
    }

    #[Test]
    public function pause_refused_because_spotify_is_already_paused_is_done(): void
    {
        $player = $this->player([SpotifyTesting::json(['error' => ['status' => 403, 'message' => 'Player command failed: Restriction violated', 'reason' => 'UNKNOWN']], 403)]);

        $player->pause();

        self::assertSame([['PUT https://api.spotify.com/v1/me/player/pause', null]], $this->calls);
    }

    #[Test]
    public function another_refusal_of_pause_stays_a_refusal(): void
    {
        $player = $this->player([SpotifyTesting::json(['error' => ['status' => 400, 'message' => 'Bad request']], 400)]);

        $this->expectException(SpotifyRefused::class);

        $player->pause();
    }

    #[Test]
    public function seek_refused_with_403_stays_a_refusal(): void
    {
        $player = $this->player([SpotifyTesting::json(['error' => ['status' => 403, 'reason' => 'UNKNOWN']], 403)]);

        $this->expectException(SpotifyRefused::class);

        $player->seek(new PositionMs(1));
    }

    #[Test]
    public function another_refusal_stays_a_refusal(): void
    {
        $player = $this->player([SpotifyTesting::json(['error' => ['status' => 403, 'reason' => 'PREMIUM_REQUIRED']], 403)]);

        try {
            $player->play(new TrackReference('spotify', self::TRACK), new PositionMs(0));
            self::fail('A 403 should stay a refusal.');
        } catch (SpotifyRefused $refused) {
            self::assertSame(403, $refused->status);
        }
        self::assertCount(1, $this->calls);
    }

    #[Test]
    public function a_rate_limit_is_source_busy(): void
    {
        $player = $this->player([SpotifyTesting::json([], 429, ['retry-after' => '2'])]);

        $this->expectException(SourceBusy::class);

        $player->seek(new PositionMs(1));
    }

    #[Test]
    public function now_asks_her_player_once_and_reads_a_track_playing_in_a_playlist(): void
    {
        $player = $this->player([SpotifyTesting::json(self::playerState())]);

        $now = $player->now();

        self::assertEquals(new NowPlaying(
            new PlayingItem(new TrackReference('spotify', self::TRACK), 'Copper Wire', ['Nordvik Collective', 'Aino'], 221000),
            new PositionMs(84000),
            true,
            new PlaylistContext('spotify', self::PLAYLIST),
        ), $now);
        self::assertSame([['GET https://api.spotify.com/v1/me/player?additional_types=episode', null]], $this->calls);
    }

    #[Test]
    public function now_reads_a_paused_track(): void
    {
        $player = $this->player([SpotifyTesting::json(['is_playing' => false] + self::playerState())]);

        self::assertFalse($player->now()?->playing);
    }

    /** @param array<string, mixed>|null $context */
    #[Test]
    #[DataProvider('noPlaylist')]
    public function a_context_that_is_no_playlist_is_none(?array $context, bool $another): void
    {
        $player = $this->player([SpotifyTesting::json(['context' => $context] + self::playerState())]);

        $now = $player->now();

        self::assertNotNull($now);
        self::assertNull($now->in);
        self::assertSame($another, $now->inAnotherContext);
    }

    /** @return iterable<string, array{array<string, mixed>|null, bool}> */
    public static function noPlaylist(): iterable
    {
        yield 'an album' => [['type' => 'album', 'uri' => 'spotify:album:1DFixLWuPkv3KT3TnV35m3'], true];
        yield 'her Liked songs' => [['type' => 'collection', 'uri' => 'spotify:user:her:collection'], true];
        yield 'none: a track on its own' => [null, false];
    }

    #[Test]
    public function a_playlist_context_in_the_old_uri_form_is_that_playlist(): void
    {
        $player = $this->player([SpotifyTesting::json(['context' => ['type' => 'playlist', 'uri' => 'spotify:user:her:playlist:'.self::PLAYLIST]] + self::playerState())]);

        self::assertEquals(new PlaylistContext('spotify', self::PLAYLIST), $player->now()?->in);
    }

    #[Test]
    public function an_episode_has_no_track_reference_but_its_name_and_show(): void
    {
        $episode = ['type' => 'episode', 'id' => '512ojhOuo1ktJprKbVcKyQ', 'name' => 'Morning talk', 'show' => ['name' => 'Dance Radio'], 'duration_ms' => 1800000];
        $player = $this->player([SpotifyTesting::json(['item' => $episode, 'currently_playing_type' => 'episode'] + self::playerState())]);

        self::assertEquals(new PlayingItem(null, 'Morning talk', ['Dance Radio'], 1800000), $player->now()?->item);
    }

    #[Test]
    public function a_local_file_has_no_track_reference_but_its_name_and_artists(): void
    {
        $local = ['type' => 'track', 'id' => null, 'is_local' => true, 'name' => 'Intro', 'artists' => [['name' => 'Her own']], 'duration_ms' => 60000, 'uri' => 'spotify:local:Her+own::Intro:60'];
        $player = $this->player([SpotifyTesting::json(['item' => $local] + self::playerState())]);

        self::assertEquals(new PlayingItem(null, 'Intro', ['Her own'], 60000), $player->now()?->item);
    }

    #[Test]
    public function an_episode_without_a_show_has_no_artists(): void
    {
        $episode = ['type' => 'episode', 'id' => '512ojhOuo1ktJprKbVcKyQ', 'name' => 'Morning talk', 'duration_ms' => 1800000];
        $player = $this->player([SpotifyTesting::json(['item' => $episode] + self::playerState())]);

        self::assertSame([], $player->now()?->item->artists);
    }

    #[Test]
    public function nothing_plays_when_spotify_answers_204(): void
    {
        $player = $this->player([new MockResponse('', ['http_code' => 204])]);

        self::assertNull($player->now());
    }

    #[Test]
    public function nothing_plays_when_spotify_names_no_item_an_ad_or_a_private_session(): void
    {
        $player = $this->player([SpotifyTesting::json(['item' => null, 'currently_playing_type' => 'ad'] + self::playerState())]);

        self::assertNull($player->now());
    }

    #[Test]
    public function a_position_spotify_leaves_out_is_the_start(): void
    {
        $player = $this->player([SpotifyTesting::json(['progress_ms' => null] + self::playerState())]);

        self::assertEquals(new PositionMs(0), $player->now()?->at);
    }

    /** @return array<string, mixed> GET me/player while she plays Copper Wire in a playlist of hers */
    private static function playerState(): array
    {
        return [
            'device' => ['id' => 'laptop-1', 'is_active' => true, 'is_restricted' => false, 'name' => 'Her laptop', 'type' => 'Computer', 'volume_percent' => 70, 'supports_volume' => true],
            'context' => ['type' => 'playlist', 'uri' => 'spotify:playlist:'.self::PLAYLIST],
            'progress_ms' => 84000,
            'is_playing' => true,
            'currently_playing_type' => 'track',
            'item' => [
                'type' => 'track', 'id' => self::TRACK, 'name' => 'Copper Wire', 'is_local' => false, 'duration_ms' => 221000,
                'artists' => [['name' => 'Nordvik Collective'], ['name' => 'Aino']], 'uri' => 'spotify:track:'.self::TRACK,
            ],
        ];
    }

    private static function accepted(): MockResponse
    {
        return new MockResponse('', ['http_code' => 204]);
    }

    private static function noActiveDevice(): MockResponse
    {
        return SpotifyTesting::json(['error' => ['status' => 404, 'message' => 'Player command failed: No active device found', 'reason' => 'NO_ACTIVE_DEVICE']], 404);
    }

    /** @param list<MockResponse> $answers in the order of the calls */
    private function player(array $answers): SpotifyPlayer
    {
        $calls = &$this->calls;

        return new SpotifyPlayer(SpotifyTesting::api(static function (string $method, string $url, array $options) use (&$calls, &$answers): MockResponse {
            $body = $options['body'] ?? null;
            $calls[] = [$method.' '.$url, \is_string($body) && '' !== $body ? $body : null];

            return array_shift($answers) ?? throw new \LogicException('No answer left for '.$url);
        }));
    }
}
