<?php

declare(strict_types=1);

namespace App\Tests\Unit\Playback\Infrastructure;

use App\Playback\Application\Port\NoActiveDevice;
use App\Playback\Application\Port\UnknownDevice;
use App\Playback\Application\Port\VolumeNotAllowed;
use App\Playback\Domain\Device;
use App\Playback\Domain\DeviceKind;
use App\Playback\Domain\NowPlaying;
use App\Playback\Domain\PlayingItem;
use App\Playback\Domain\PlaylistContext;
use App\Playback\Domain\PositionMs;
use App\Playback\Domain\TrackReference;
use App\Playback\Domain\VolumePercent;
use App\Playback\Infrastructure\Fake\FakePlayer;
use App\Playback\Infrastructure\Fake\FakePlayerState;
use App\Shared\Application\ActingUser;
use App\Shared\Domain\UserId;
use App\Tests\Support\TestUser;
use Monolog\Handler\TestHandler;
use Monolog\Level;
use Monolog\Logger;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Clock\MockClock;

final class FakePlayerTest extends TestCase
{
    private const string OTHER_USER = '019ab0c0-2222-7000-8000-000000000002';

    private TestHandler $log;
    private ArrayAdapter $cache;
    private MockClock $clock;
    private ActingUser $acting;

    /** @var list<array{string, string}> what the player asked the fake source's catalog */
    private array $asked = [];

    protected function setUp(): void
    {
        $this->log = new TestHandler();
        $this->cache = new ArrayAdapter();
        $this->clock = new MockClock('2026-12-26T10:00:00+00:00');
        $this->acting = new ActingUser();
        $this->acting->actAs(TestUser::id());
    }

    #[Test]
    public function logs_every_command_it_receives_in_order(): void
    {
        $player = $this->player(true);

        $player->play(new TrackReference('fake', 't1'), new PositionMs(0));
        $player->seek(new PositionMs(80000));
        $player->pause();
        $player->resume();
        $player->setVolume(new VolumePercent(40));
        $player->playOn(FakePlayer::PHONE);
        $player->play(new TrackReference('fake', 't2'), new PositionMs(0), new PlaylistContext('fake', 'flowing_2025'));

        self::assertSame([
            ['fake_player.play', ['source' => 'fake', 'reference' => 't1', 'position_ms' => 0, 'playlist' => null]],
            ['fake_player.seek', ['position_ms' => 80000]],
            ['fake_player.pause', []],
            ['fake_player.resume', []],
            ['fake_player.volume', ['percent' => 40]],
            ['fake_player.play_on', ['device' => 'fake-phone']],
            ['fake_player.play', ['source' => 'fake', 'reference' => 't2', 'position_ms' => 0, 'playlist' => 'flowing_2025']],
        ], $this->logged());
        self::assertSame(['play', 'seek', 'pause', 'resume', 'volume', 'play_on', 'play'], $player->commands());
        self::assertEquals(new PlaylistContext('fake', 'flowing_2025'), $player->playedIn());
    }

    #[Test]
    public function without_an_active_device_every_command_is_refused_and_logged(): void
    {
        $player = $this->player(false);

        foreach ([
            static fn () => $player->play(new TrackReference('fake', 't1'), new PositionMs(0)),
            static fn () => $player->pause(),
            static fn () => $player->seek(new PositionMs(1)),
            static fn () => $player->resume(),
            static fn () => $player->playOn(FakePlayer::PHONE),
            static fn () => $player->setVolume(new VolumePercent(40)),
        ] as $command) {
            try {
                $command();
                self::fail('NoActiveDevice expected');
            } catch (NoActiveDevice) {
            }
        }

        self::assertSame([['fake_player.refused', ['command' => 'play', 'reason' => 'no_active_device']],
            ['fake_player.refused', ['command' => 'pause', 'reason' => 'no_active_device']],
            ['fake_player.refused', ['command' => 'seek', 'reason' => 'no_active_device']],
            ['fake_player.refused', ['command' => 'resume', 'reason' => 'no_active_device']],
            ['fake_player.refused', ['command' => 'play_on', 'reason' => 'no_active_device']],
            ['fake_player.refused', ['command' => 'volume', 'reason' => 'no_active_device']]], $this->logged());
        self::assertSame([], $player->commands(), 'a refused command was not played');
    }

    #[Test]
    public function a_device_can_appear_and_vanish_for_a_test(): void
    {
        $player = $this->player(false);
        $player->setActiveDevice(true);
        $player->pause();
        self::assertSame(['pause'], $player->commands());
    }

    #[Test]
    public function nothing_plays_before_anything_was_played(): void
    {
        self::assertNull($this->player(true)->now());
    }

    #[Test]
    public function what_it_played_plays_on_with_the_clock_also_for_a_new_instance_on_the_same_cache(): void
    {
        $this->player(true)->play(new TrackReference('fake', 't1'), new PositionMs(30000), new PlaylistContext('fake', 'flowing_2025'));

        $this->clock->sleep(60);

        self::assertEquals(new NowPlaying(new PlayingItem(new TrackReference('fake', 't1'), 'Track One', ['Mika Holm'], 200000), new PositionMs(90000), true, new PlaylistContext('fake', 'flowing_2025'), device: self::laptop(true)),
            $this->player(true)->now(), 'the next request makes a new player');
    }

    #[Test]
    public function paused_it_holds_the_position_and_a_seek_moves_it(): void
    {
        $player = $this->player(true);
        $player->play(new TrackReference('fake', 't1'), new PositionMs(0));
        $this->clock->sleep(10);
        $player->pause();
        $this->clock->sleep(60);
        self::assertEquals(new PositionMs(10000), $player->now()?->at);
        self::assertFalse($player->now()?->playing);

        $player->seek(new PositionMs(80000));
        $this->clock->sleep(5);

        self::assertEquals(new PositionMs(80000), $player->now()?->at, 'paused, it stays where the seek put it');
    }

    #[Test]
    public function a_seek_while_playing_counts_on_from_there(): void
    {
        $player = $this->player(true);
        $player->play(new TrackReference('fake', 't1'), new PositionMs(0));
        $this->clock->sleep(10);
        $player->seek(new PositionMs(80000));
        $this->clock->sleep(5);

        self::assertEquals(new PositionMs(85000), $player->now()?->at);
        self::assertTrue($player->now()?->playing);
    }

    #[Test]
    public function resumed_it_plays_on_from_where_it_paused_in_the_same_playlist(): void
    {
        $player = $this->player(true);
        $player->play(new TrackReference('fake', 't1'), new PositionMs(30000), new PlaylistContext('fake', 'flowing_2025'));
        $this->clock->sleep(10);
        $player->pause();
        $this->clock->sleep(60);

        $player->resume();
        $this->clock->sleep(5);

        self::assertEquals(new NowPlaying(new PlayingItem(new TrackReference('fake', 't1'), 'Track One', ['Mika Holm'], 200000), new PositionMs(45000), true, new PlaylistContext('fake', 'flowing_2025'), device: self::laptop(true)),
            $this->player(true)->now());
    }

    #[Test]
    public function resumed_while_playing_it_plays_on_without_a_jump(): void
    {
        $player = $this->player(true);
        $player->play(new TrackReference('fake', 't1'), new PositionMs(0));
        $this->clock->sleep(10);

        $player->resume();
        $this->clock->sleep(5);

        self::assertEquals(new PositionMs(15000), $player->now()?->at);
        self::assertTrue($player->now()?->playing);
    }

    #[Test]
    public function pause_seek_and_resume_before_anything_played_keep_nothing_playing(): void
    {
        $player = $this->player(true);
        $player->pause();
        $player->seek(new PositionMs(1));
        $player->resume();

        self::assertNull($player->now());
    }

    #[Test]
    public function each_user_has_the_djs_own_player(): void
    {
        $this->player(true)->play(new TrackReference('fake', 't1'), new PositionMs(0));

        $this->acting->actAs(UserId::fromString(self::OTHER_USER));

        self::assertNull($this->player(true)->now());
    }

    #[Test]
    public function without_an_active_device_nothing_plays(): void
    {
        $player = $this->player(true);
        $player->play(new TrackReference('fake', 't1'), new PositionMs(0));

        $player->setActiveDevice(false);

        self::assertNull($player->now());
    }

    #[Test]
    #[DataProvider('unreadable')]
    public function an_entry_it_cannot_read_is_nothing_played(mixed $stored): void
    {
        $this->cache->save($this->cache->getItem(TestUser::ID)->set($stored));

        self::assertNull($this->player(true)->now());
    }

    /** @return iterable<string, array{mixed}> */
    public static function unreadable(): iterable
    {
        $now = new FakePlayerState(new TrackReference('fake', 't1'), new PlaylistContext('fake', 'flowing_2025'), 0, 0, true, FakePlayer::LAPTOP, 70)->toArray();
        yield 'another version' => [['version' => 2] + $now];
        yield 'no version' => [array_diff_key($now, ['version' => true])];
        yield 'an object, as an older shape stored it' => [new \stdClass()];
        yield 'text' => ['t1'];
    }

    #[Test]
    public function it_stores_a_plain_array_with_its_version(): void
    {
        $this->player(true)->play(new TrackReference('fake', 't1'), new PositionMs(30000), new PlaylistContext('fake', 'flowing_2025'));

        self::assertSame(['version' => 3, 'track' => ['source' => 'fake', 'id' => 't1'], 'in' => ['source' => 'fake', 'id' => 'flowing_2025'],
            'positionMs' => 30000, 'atMs' => 1798279200000, 'playing' => true, 'deviceId' => 'fake-laptop', 'volume' => 70], $this->cache->getItem(TestUser::ID)->get());
    }

    #[Test]
    public function a_device_chosen_before_the_first_play_holds_nothing_standing_still_at_0(): void
    {
        $this->player(true)->playOn(FakePlayer::PHONE);

        self::assertSame(['version' => 3, 'track' => null, 'in' => null, 'positionMs' => 0, 'atMs' => 0, 'playing' => false, 'deviceId' => FakePlayer::PHONE, 'volume' => 70],
            $this->cache->getItem(TestUser::ID)->get());
    }

    /** The fake source names what it plays, as Spotify does, whether or not it is in the DJ's library; it may not know it. */
    #[Test]
    public function it_names_what_plays_as_its_source_does(): void
    {
        $player = $this->player(true);
        $player->play(new TrackReference('fake', 't2'), new PositionMs(0));

        self::assertEquals(new PlayingItem(new TrackReference('fake', 't2'), '', [], 0), $player->now()?->item, 'a track its source does not know');
        self::assertSame([['fake', 't2']], $this->asked);
    }

    #[Test]
    public function the_demo_reset_makes_every_player_forget(): void
    {
        $player = $this->player(true);
        $player->play(new TrackReference('fake', 't1'), new PositionMs(0));

        $player->forgetAll();

        self::assertNull($this->player(true)->now());
    }

    #[Test]
    public function it_has_three_devices_and_plays_on_the_laptop_until_the_dj_chooses_another(): void
    {
        $player = $this->player(true);

        self::assertEquals([
            self::laptop(true),
            new Device('fake-phone', 'Fake phone', DeviceKind::Phone, false, true, null),
            new Device('fake-tv', 'Fake TV', DeviceKind::Tv, false, false, null),
        ], $player->devices());
        self::assertSame('fake-laptop', $player->deviceId());
    }

    #[Test]
    public function without_an_active_device_it_lists_none(): void
    {
        self::assertSame([], $this->player(false)->devices());
    }

    #[Test]
    public function play_on_moves_what_plays_to_that_device_playing_or_paused_as_it_was(): void
    {
        $player = $this->player(true);
        $player->play(new TrackReference('fake', 't1'), new PositionMs(30000));
        $this->clock->sleep(10);
        $player->pause();

        $player->playOn(FakePlayer::PHONE);
        $this->clock->sleep(5);

        $now = $this->player(true)->now();
        self::assertNotNull($now);
        self::assertEquals(new Device('fake-phone', 'Fake phone', DeviceKind::Phone, true, true, null), $now->device);
        self::assertFalse($now->playing);
        self::assertEquals(new PositionMs(40000), $now->at);
        self::assertSame([false, true, false], array_map(static fn (Device $device): bool => $device->active, $player->devices()));
    }

    #[Test]
    public function playing_it_plays_on_there_without_a_jump(): void
    {
        $player = $this->player(true);
        $player->play(new TrackReference('fake', 't1'), new PositionMs(0));
        $this->clock->sleep(10);

        $player->playOn(FakePlayer::PHONE);
        $this->clock->sleep(5);

        self::assertTrue($player->now()?->playing);
        self::assertEquals(new PositionMs(15000), $player->now()->at);
    }

    #[Test]
    public function with_nothing_played_the_next_play_goes_to_the_device_the_dj_chose(): void
    {
        $player = $this->player(true);
        $player->playOn(FakePlayer::PHONE);

        self::assertNull($player->now(), 'choosing a device plays nothing');

        $player->play(new TrackReference('fake', 't1'), new PositionMs(0));

        self::assertSame('fake-phone', $this->player(true)->now()?->device?->id);
    }

    #[Test]
    #[DataProvider('notToChoose')]
    public function play_on_a_device_it_does_not_have_or_that_takes_no_commands_is_unknown_device(string $deviceId): void
    {
        $player = $this->player(true);

        try {
            $player->playOn($deviceId);
            self::fail('Not a device to play on.');
        } catch (UnknownDevice) {
        }
        self::assertSame([], $player->commands());
        self::assertSame('fake-laptop', $player->deviceId());
        self::assertSame([['fake_player.refused', ['command' => 'play_on', 'reason' => 'unknown_device', 'device' => $deviceId]]], $this->logged());
    }

    /** @return iterable<string, array{string}> */
    public static function notToChoose(): iterable
    {
        yield 'the TV' => ['fake-tv'];
        yield 'a device it does not have' => ['dj-real-phone'];
    }

    #[Test]
    public function the_laptop_keeps_the_volume_the_dj_set_also_for_a_new_instance_and_after_another_device(): void
    {
        $player = $this->player(true);
        $player->setVolume(new VolumePercent(40));
        $player->playOn(FakePlayer::PHONE);
        $player->playOn(FakePlayer::LAPTOP);
        $player->play(new TrackReference('fake', 't1'), new PositionMs(0));

        $again = $this->player(true);
        self::assertEquals(new VolumePercent(40), $again->devices()[0]->volume);
        self::assertEquals(new VolumePercent(40), $again->now()?->device?->volume);
    }

    #[Test]
    public function a_volume_before_anything_played_plays_nothing(): void
    {
        $player = $this->player(true);
        $player->setVolume(new VolumePercent(0));

        self::assertNull($player->now());
        self::assertEquals(new VolumePercent(0), $player->devices()[0]->volume);
        self::assertSame('fake-laptop', $player->deviceId());
    }

    #[Test]
    public function the_phone_sets_its_own_volume_so_it_refuses_one_as_spotify_does(): void
    {
        $player = $this->player(true);
        $player->playOn(FakePlayer::PHONE);

        try {
            $player->setVolume(new VolumePercent(40));
            self::fail('The phone sets its own volume.');
        } catch (VolumeNotAllowed) {
        }
        self::assertSame(['play_on'], $player->commands());
        self::assertSame([['fake_player.play_on', ['device' => 'fake-phone']],
            ['fake_player.refused', ['command' => 'volume', 'reason' => 'volume_not_allowed']]], $this->logged());
        self::assertEquals(new VolumePercent(70), $player->devices()[0]->volume, 'the laptop keeps its own');
    }

    private static function laptop(bool $active): Device
    {
        return new Device('fake-laptop', 'Fake laptop', DeviceKind::Computer, $active, true, new VolumePercent(70));
    }

    private function player(bool $active): FakePlayer
    {
        $catalog = function (string $source, string $externalId): ?array {
            $this->asked[] = [$source, $externalId];

            return 't1' === $externalId ? ['title' => 'Track One', 'artists' => ['Mika Holm'], 'durationMs' => 200000] : null;
        };

        return new FakePlayer(new Logger('test', [$this->log]), $active, $this->cache, $this->clock, $this->acting, $catalog);
    }

    /** @return list<array{string, array<mixed>}> */
    private function logged(): array
    {
        return array_values(array_map(static fn ($record): array => [$record->message, $record->context], $this->log->getRecords()));
    }
}
