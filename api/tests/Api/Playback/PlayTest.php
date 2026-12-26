<?php

declare(strict_types=1);

namespace App\Tests\Api\Playback;

use App\Playback\Domain\PlaylistContext;
use App\Playback\Domain\TrackReference;
use App\Playback\Infrastructure\Fake\FakePlayer;
use App\Tests\Api\ApiTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

/** POST /api/commands/play, pause, seek and resume on the fake player. */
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
    public function a_playlist_id_not_in_her_index_answers_404_and_plays_nothing(): void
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
    }

    /** @param array<mixed> $body */
    private function post(string $command, array $body): void
    {
        $this->client->request('POST', '/api/commands/'.$command, server: ['CONTENT_TYPE' => 'application/json'], content: json_encode($body, \JSON_THROW_ON_ERROR));
    }
}
