<?php

declare(strict_types=1);

namespace App\Tests\Behat;

use App\Library\Infrastructure\Fake\FakePlaylist;
use App\Library\Infrastructure\Fake\FakeSourceState;
use App\Library\Infrastructure\Fake\FakeSourceStore;
use App\Playback\Domain\PlaylistContext;
use App\Playback\Infrastructure\Fake\FakePlayer;
use App\Tests\Support\Database;
use App\Tests\Support\FakeSource;
use Behat\Hook\AfterScenario;
use Behat\Hook\BeforeScenario;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use Behat\Behat\Context\Context;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Assert;
use Symfony\Component\Clock\Clock;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\HttpFoundation\Request;

/**
 * US7 against the fake player: "plays in Spotify" is the command the fake player received, and "a message to open
 * Spotify" is the API's 409 no_active_device that the player bar turns into it. A track of the source playlist is
 * played with that playlist's id, as its row does (source-playlist.component). The fake player keeps what it played,
 * so "back in Flowkey" is the bar's GET /api/player, on a clock the scenario moves. Its devices are the fake ones: the
 * device list is GET /api/player/devices, choosing one POST /api/commands/play-on.
 */
final class PlayerContext implements Context
{
    private const string SET = 'perjantaitanssit_21_11';

    private int $status = 0;
    private string $error = '';
    /** Our id of the source playlist the scenario opened. */
    private ?string $playlistId = null;
    /** @var array<mixed> what GET /api/player answered */
    private array $bar = [];
    /** @var list<array<mixed>> what GET /api/player/devices answered */
    private array $devices = [];

    public function __construct(private FakePlayer $player, private TestApi $api, private FakeSourceStore $source, private Connection $connection)
    {
    }

    #[Given('Spotify is active on my laptop')]
    public function spotifyIsActive(): void
    {
        $this->player->setActiveDevice(true);
    }

    #[Given('Spotify is not open on any of my devices')]
    public function noActiveDevice(): void
    {
        $this->player->setActiveDevice(false);
    }

    #[BeforeScenario]
    public function noSourcePlaylist(): void
    {
        $this->playlistId = null;
    }

    #[AfterScenario]
    public function realTimeAgain(): void
    {
        Clock::set(new NativeClock());
    }

    #[Given('":title" is in my source playlist')]
    public function isInMySourcePlaylist(string $title): void
    {
        Database::empty($this->connection);
        $items = FakeSource::items(['Opener', $title, 'Closer']);
        $this->source->save(new FakeSourceState(
            [new FakePlaylist(self::SET, 'Perjantaitanssit 21.11', true, FakePlaylist::snapshotOf($items), $items)],
            [FakeSource::track('Opener'), FakeSource::track($title), FakeSource::track('Closer')],
        ));
        $this->api->readLibrary();
        $id = $this->connection->fetchOne('SELECT id FROM playlist WHERE external_id = :id', ['id' => self::SET]);
        Assert::assertIsString($id);
        $this->playlistId = $id;
    }

    #[When('I click play on ":title" in the source playlist')]
    public function iClickPlayInTheSourcePlaylist(string $title): void
    {
        Assert::assertNotNull($this->playlistId, 'a source playlist is open');
        $this->play($title, ['playlistId' => $this->playlistId]);
    }

    #[When('I click play on ":title"')]
    public function iClickPlay(string $title): void
    {
        $this->play($title, []);
    }

    /** @param array<string, string> $in the playlist it is played in, when it is */
    private function play(string $title, array $in): void
    {
        $response = $this->api->handle(Request::create('/api/commands/play', 'POST', server: ['CONTENT_TYPE' => 'application/json'], content: json_encode(
            ['source' => 'fake', 'reference' => $title, 'positionMs' => 0] + $in,
            \JSON_THROW_ON_ERROR,
        )));
        $this->status = $response->getStatusCode();
        $body = json_decode((string) $response->getContent(), true);
        $this->error = \is_array($body) && \is_string($body['error'] ?? null) ? $body['error'] : '';
    }

    #[Given('":title" has been playing in Spotify for a minute')]
    public function hasBeenPlayingForAMinute(string $title): void
    {
        $clock = new MockClock('2026-12-26T21:00:00+00:00');
        Clock::set($clock);
        $this->play($title, []);
        Assert::assertSame(204, $this->status);
        $clock->sleep(60);
    }

    #[When('I come back to Flowkey')]
    public function iComeBack(): void
    {
        $response = $this->api->handle(Request::create('/api/player?reason=focus'));
        Assert::assertSame(200, $response->getStatusCode());
        $body = json_decode((string) $response->getContent(), true, flags: \JSON_THROW_ON_ERROR);
        Assert::assertIsArray($body);
        $this->bar = $body;
    }

    #[Then('the player bar shows ":title" playing, a minute in')]
    public function theBarShowsItPlayingAMinuteIn(string $title): void
    {
        $track = $this->bar['track'] ?? null;
        Assert::assertIsArray($track);
        Assert::assertSame($title, $track['title']);
        Assert::assertSame('playing', $this->bar['state']);
        Assert::assertSame(60000, $this->bar['positionMs']);
    }

    #[When('I open the device list')]
    public function iOpenTheDeviceList(): void
    {
        $response = $this->api->handle(Request::create('/api/player/devices'));
        Assert::assertSame(200, $response->getStatusCode());
        $devices = json_decode((string) $response->getContent(), true, flags: \JSON_THROW_ON_ERROR);
        Assert::assertIsList($devices);
        /** @var list<array<mixed>> $devices */
        $this->devices = $devices;
    }

    #[Then('it lists ":active" as the one it plays on, ":other", and ":greyed" that takes no commands')]
    public function itListsTheDevices(string $active, string $other, string $greyed): void
    {
        Assert::assertSame([
            ['name' => $active, 'active' => true, 'takesCommands' => true],
            ['name' => $other, 'active' => false, 'takesCommands' => true],
            ['name' => $greyed, 'active' => false, 'takesCommands' => false],
        ], array_map(static fn (array $device): array => ['name' => $device['name'], 'active' => $device['active'], 'takesCommands' => $device['takesCommands']], $this->devices));
    }

    #[When('I choose ":name"')]
    public function iChoose(string $name): void
    {
        $device = array_find($this->devices, static fn (array $device): bool => $name === $device['name']);
        Assert::assertNotNull($device, $name.' is in the list');
        $response = $this->api->handle(Request::create('/api/commands/play-on', 'POST', server: ['CONTENT_TYPE' => 'application/json'],
            content: json_encode(['deviceId' => $device['id']], \JSON_THROW_ON_ERROR)));
        Assert::assertSame(204, $response->getStatusCode());
    }

    #[Then('the player bar shows ":title" playing on ":device", a minute in')]
    public function theBarShowsItPlayingOn(string $title, string $device): void
    {
        $this->theBarShowsItPlayingAMinuteIn($title);
        $on = $this->bar['device'] ?? null;
        Assert::assertIsArray($on);
        Assert::assertSame($device, $on['name']);
    }

    #[Then('":title" plays in Spotify on my laptop')]
    public function playsInSpotify(string $title): void
    {
        Assert::assertSame(204, $this->status, $title);
        Assert::assertSame(['play'], $this->player->commands());
    }

    #[Then('it plays as part of the source playlist, so my transitions follow')]
    public function playsInTheSourcePlaylist(): void
    {
        Assert::assertEquals(new PlaylistContext('fake', self::SET), $this->player->playedIn());
    }

    #[Then('I see a message to open Spotify')]
    public function aMessageToOpenSpotify(): void
    {
        Assert::assertSame(409, $this->status);
        Assert::assertSame('no_active_device', $this->error);
    }

    #[Then('Spotify played nothing')]
    public function playedNothing(): void
    {
        Assert::assertSame([], $this->player->commands());
    }
}
