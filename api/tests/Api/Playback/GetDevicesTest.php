<?php

declare(strict_types=1);

namespace App\Tests\Api\Playback;

use App\Playback\Infrastructure\Fake\FakePlayer;
use App\Tests\Api\ApiTestCase;
use Monolog\Handler\TestHandler;
use Monolog\Logger;
use PHPUnit\Framework\Attributes\Test;

/** GET /api/player/devices on the fake player's three devices. */
final class GetDevicesTest extends ApiTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->client->disableReboot();
        $this->service(FakePlayer::class)->setActiveDevice(true);
    }

    #[Test]
    public function it_lists_the_djs_devices_the_one_it_plays_on_checked_and_logs_the_question(): void
    {
        $log = $this->log();

        $this->client->request('GET', '/api/player/devices');

        self::assertResponseIsSuccessful();
        self::assertSame([
            ['id' => 'fake-laptop', 'name' => 'Fake laptop', 'kind' => 'computer', 'active' => true, 'takesCommands' => true, 'takesVolume' => true, 'volumePercent' => 70],
            ['id' => 'fake-phone', 'name' => 'Fake phone', 'kind' => 'phone', 'active' => false, 'takesCommands' => true, 'takesVolume' => false, 'volumePercent' => null],
            ['id' => 'fake-tv', 'name' => 'Fake TV', 'kind' => 'tv', 'active' => false, 'takesCommands' => false, 'takesVolume' => false, 'volumePercent' => null],
        ], $this->json());
        self::assertSame([['count' => 3, 'taking_commands' => 2, 'active_kind' => 'computer']],
            array_values(array_map(static fn ($record): array => $record->context, array_filter($log->getRecords(), static fn ($record): bool => 'player.devices' === $record->message))));
    }

    #[Test]
    public function after_play_on_the_phone_is_checked(): void
    {
        $this->client->request('POST', '/api/commands/play-on', server: ['CONTENT_TYPE' => 'application/json'], content: '{"deviceId":"fake-phone"}');

        $this->client->request('GET', '/api/player/devices');

        self::assertSame([false, true, false], array_column($this->json(), 'active'));
    }

    #[Test]
    public function with_no_spotify_app_open_it_lists_none(): void
    {
        $log = $this->log();
        $this->service(FakePlayer::class)->setActiveDevice(false);

        $this->client->request('GET', '/api/player/devices');

        self::assertResponseIsSuccessful();
        self::assertSame('[]', $this->client->getResponse()->getContent());
        self::assertSame([['count' => 0, 'taking_commands' => 0, 'active_kind' => null]],
            array_values(array_map(static fn ($record): array => $record->context, array_filter($log->getRecords(), static fn ($record): bool => 'player.devices' === $record->message))));
    }

    #[Test]
    public function the_dj_has_to_be_logged_in(): void
    {
        $this->logOut();

        $this->client->request('GET', '/api/player/devices');

        self::assertResponseStatusCodeSame(401);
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
}
