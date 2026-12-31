<?php

declare(strict_types=1);

namespace App\Tests\Api\Playback;

use App\Playback\Domain\PlaylistContext;
use App\Playback\Domain\TrackReference;
use App\Playback\Infrastructure\Fake\FakePlayer;
use App\Tests\Api\ApiTestCase;
use Monolog\Handler\TestHandler;
use Monolog\Logger;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

/** POST /api/commands/play, pause, seek, resume, play-on and set-volume on the fake player. */
final class PlayTest extends ApiTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->client->disableReboot();
        $this->service(FakePlayer::class)->setActiveDevice(true);
    }

    #[Test]
    public function play_answers_204_and_logs_the_command(): void
    {
        $this->post('play', ['source' => 'fake', 'reference' => 'KcoOA5EFSjtqYbKw7wKboX', 'positionMs' => 30000]);

        self::assertResponseStatusCodeSame(204);
        self::assertSame('', $this->client->getResponse()->getContent());
        self::assertSame(['play'], $this->service(FakePlayer::class)->commands());
        self::assertNull($this->service(FakePlayer::class)->playedIn());
    }

    #[Test]
    public function with_a_playlist_id_the_track_plays_in_that_playlist(): void
    {
        $this->givenTheSample();

        $this->post('play', ['source' => 'fake', 'reference' => 'KcoOA5EFSjtqYbKw7wKboX', 'positionMs' => 0, 'playlistId' => $this->playlistId('Flowing 2025')]);

        self::assertResponseStatusCodeSame(204);
        self::assertEquals(new PlaylistContext('fake', 'flowing_2025'), $this->service(FakePlayer::class)->playedIn());
    }

    #[Test]
    public function a_playlist_id_not_in_the_djs_index_answers_404_and_plays_nothing(): void
    {
        $this->post('play', ['source' => 'fake', 'reference' => 'x', 'positionMs' => 0, 'playlistId' => '019ab0c0-1111-7000-8000-00000000dead']);

        self::assertResponseStatusCodeSame(404);
        self::assertSame('unknown_playlist', $this->json()['error']);
        self::assertSame([], $this->service(FakePlayer::class)->commands());
    }

    #[Test]
    public function pause_seek_and_resume_answer_204(): void
    {
        $this->post('seek', ['positionMs' => 90000]);
        self::assertResponseStatusCodeSame(204);
        $this->post('pause', []);
        self::assertResponseStatusCodeSame(204);
        $this->post('resume', []);
        self::assertResponseStatusCodeSame(204);
        self::assertSame('', $this->client->getResponse()->getContent());

        self::assertSame(['seek', 'pause', 'resume'], $this->service(FakePlayer::class)->commands());
    }

    #[Test]
    public function resume_plays_on_from_where_it_paused(): void
    {
        $this->post('play', ['source' => 'fake', 'reference' => 'KcoOA5EFSjtqYbKw7wKboX', 'positionMs' => 30000]);
        $this->post('pause', []);

        $this->post('resume', []);

        self::assertResponseStatusCodeSame(204);
        $now = $this->service(FakePlayer::class)->now();
        self::assertTrue($now?->playing);
        self::assertEquals(new TrackReference('fake', 'KcoOA5EFSjtqYbKw7wKboX'), $now->item->track);
    }

    #[Test]
    public function play_on_moves_what_plays_to_that_device_and_logs_it(): void
    {
        $log = $this->log();
        $this->post('play', ['source' => 'fake', 'reference' => 'KcoOA5EFSjtqYbKw7wKboX', 'positionMs' => 30000]);

        $this->post('play-on', ['deviceId' => 'fake-phone']);

        self::assertResponseStatusCodeSame(204);
        self::assertSame('', $this->client->getResponse()->getContent());
        self::assertSame(['play', 'play_on'], $this->service(FakePlayer::class)->commands());
        self::assertSame('fake-phone', $this->service(FakePlayer::class)->deviceId());
        self::assertTrue($this->service(FakePlayer::class)->now()?->playing);
        self::assertSame([['device' => 'fake-phone']], $this->logged($log, 'player.transferred'));
    }

    #[Test]
    public function play_on_with_nothing_playing_is_where_the_next_play_goes(): void
    {
        $this->post('play-on', ['deviceId' => 'fake-phone']);
        self::assertResponseStatusCodeSame(204);

        $this->post('play', ['source' => 'fake', 'reference' => 'KcoOA5EFSjtqYbKw7wKboX', 'positionMs' => 0]);

        self::assertSame('fake-phone', $this->service(FakePlayer::class)->now()?->device?->id);
    }

    /** A device that went away (or one that takes no commands, which the menu does not offer). */
    #[Test]
    #[DataProvider('unknownDevices')]
    public function play_on_a_device_the_dj_does_not_have_answers_404_unknown_device(string $deviceId): void
    {
        $log = $this->log();

        $this->post('play-on', ['deviceId' => $deviceId]);

        self::assertResponseStatusCodeSame(404);
        self::assertSame('unknown_device', $this->json()['error']);
        self::assertSame('fake-laptop', $this->service(FakePlayer::class)->deviceId());
        self::assertSame([], $this->logged($log, 'player.transferred'));
    }

    /** @return iterable<string, array{string}> */
    public static function unknownDevices(): iterable
    {
        yield 'gone' => ['dj-old-phone'];
        yield 'takes no commands' => ['fake-tv'];
    }

    #[Test]
    public function set_volume_sets_it_on_the_device_it_plays_on_and_logs_it(): void
    {
        $log = $this->log();

        $this->post('set-volume', ['percent' => 40]);

        self::assertResponseStatusCodeSame(204);
        self::assertSame('', $this->client->getResponse()->getContent());
        self::assertSame(['volume'], $this->service(FakePlayer::class)->commands());
        self::assertSame(40, $this->service(FakePlayer::class)->devices()[0]->volume?->value);
        self::assertSame([['percent' => 40]], $this->logged($log, 'player.volume'));
    }

    #[Test]
    public function set_volume_on_a_device_that_sets_its_own_answers_409_volume_not_allowed(): void
    {
        $this->post('play-on', ['deviceId' => 'fake-phone']);
        $log = $this->log();

        $this->post('set-volume', ['percent' => 40]);

        self::assertResponseStatusCodeSame(409);
        self::assertSame('volume_not_allowed', $this->json()['error']);
        self::assertSame(['play_on'], $this->service(FakePlayer::class)->commands());
        self::assertSame([], $this->logged($log, 'player.volume'));
    }

    /** @param array<mixed> $body */
    #[Test]
    #[DataProvider('commands')]
    public function no_active_device_answers_409_no_active_device(string $command, array $body): void
    {
        $this->service(FakePlayer::class)->setActiveDevice(false);

        $this->post($command, $body);

        self::assertResponseStatusCodeSame(409);
        self::assertSame('no_active_device', $this->json()['error']);
        self::assertSame([], $this->service(FakePlayer::class)->commands());
    }

    /** @return iterable<string, array{string, array<mixed>}> */
    public static function commands(): iterable
    {
        yield 'play' => ['play', ['source' => 'fake', 'reference' => 'x', 'positionMs' => 0]];
        yield 'pause' => ['pause', []];
        yield 'seek' => ['seek', ['positionMs' => 5]];
        yield 'resume' => ['resume', []];
        yield 'play-on' => ['play-on', ['deviceId' => 'fake-phone']];
        yield 'set-volume' => ['set-volume', ['percent' => 40]];
    }

    /** @param array<mixed> $body */
    #[Test]
    #[DataProvider('badBodies')]
    public function a_malformed_command_answers_400(string $command, array $body): void
    {
        $this->post($command, $body);

        self::assertResponseStatusCodeSame(400);
        self::assertSame('invalid_command', $this->json()['error']);
        self::assertSame([], $this->service(FakePlayer::class)->commands());
    }

    /** @return iterable<string, array{string, array<mixed>}> */
    public static function badBodies(): iterable
    {
        yield 'play without reference' => ['play', ['source' => 'fake', 'positionMs' => 0]];
        yield 'play with a negative position' => ['play', ['source' => 'fake', 'reference' => 'x', 'positionMs' => -1]];
        yield 'play in a playlist id that is no UUID' => ['play', ['source' => 'fake', 'reference' => 'x', 'positionMs' => 0, 'playlistId' => 'flowing_2025']];
        yield 'seek without position' => ['seek', []];
        yield 'play-on without a device' => ['play-on', []];
        yield 'play-on with an empty device' => ['play-on', ['deviceId' => '']];
        yield 'set-volume without a percent' => ['set-volume', []];
        yield 'set-volume below 0' => ['set-volume', ['percent' => -1]];
        yield 'set-volume above 100' => ['set-volume', ['percent' => 101]];
        yield 'set-volume as text' => ['set-volume', ['percent' => '40']];
        yield 'set-volume with a fraction' => ['set-volume', ['percent' => 40.5]];
    }

    /** The app's log from here on (it logs at warning and up to a file in tests). */
    private function log(): TestHandler
    {
        $logger = self::getContainer()->get('logger');
        self::assertInstanceOf(Logger::class, $logger);
        $log = new TestHandler();
        $logger->pushHandler($log);

        return $log;
    }

    /** @return list<array<mixed>> the context of each line with that message */
    private function logged(TestHandler $log, string $message): array
    {
        return array_values(array_map(static fn ($record): array => $record->context, array_filter($log->getRecords(), static fn ($record): bool => $message === $record->message)));
    }

    /** @param array<mixed> $body */
    private function post(string $command, array $body): void
    {
        $this->client->request('POST', '/api/commands/'.$command, server: ['CONTENT_TYPE' => 'application/json'], content: json_encode($body, \JSON_THROW_ON_ERROR));
    }
}
