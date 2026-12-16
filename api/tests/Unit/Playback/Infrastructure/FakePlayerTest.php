<?php

declare(strict_types=1);

namespace App\Tests\Unit\Playback\Infrastructure;

use App\Playback\Application\Port\NoActiveDevice;
use App\Playback\Domain\PlaylistContext;
use App\Playback\Domain\PositionMs;
use App\Playback\Domain\TrackReference;
use App\Playback\Infrastructure\Fake\FakePlayer;
use Monolog\Handler\TestHandler;
use Monolog\Level;
use Monolog\Logger;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class FakePlayerTest extends TestCase
{
    private TestHandler $log;

    protected function setUp(): void
    {
        $this->log = new TestHandler();
    }

    #[Test]
    public function logs_every_command_it_receives_in_order(): void
    {
        $player = $this->player(true);

        $player->play(new TrackReference('fake', 't1'), new PositionMs(0));
        $player->seek(new PositionMs(80000));
        $player->pause();
        $player->play(new TrackReference('fake', 't2'), new PositionMs(0), new PlaylistContext('fake', 'flowing_2025'));

        self::assertSame([
            ['fake_player.play', ['source' => 'fake', 'reference' => 't1', 'position_ms' => 0, 'playlist' => null]],
            ['fake_player.seek', ['position_ms' => 80000]],
            ['fake_player.pause', []],
            ['fake_player.play', ['source' => 'fake', 'reference' => 't2', 'position_ms' => 0, 'playlist' => 'flowing_2025']],
        ], $this->logged());
        self::assertSame(['play', 'seek', 'pause', 'play'], $player->commands());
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
        ] as $command) {
            try {
                $command();
                self::fail('NoActiveDevice expected');
            } catch (NoActiveDevice) {
            }
        }

        self::assertSame([['fake_player.refused', ['command' => 'play', 'reason' => 'no_active_device']],
            ['fake_player.refused', ['command' => 'pause', 'reason' => 'no_active_device']],
            ['fake_player.refused', ['command' => 'seek', 'reason' => 'no_active_device']]], $this->logged());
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

    private function player(bool $active): FakePlayer
    {
        return new FakePlayer(new Logger('test', [$this->log]), $active);
    }

    /** @return list<array{string, array<mixed>}> */
    private function logged(): array
    {
        return array_values(array_map(static fn ($record): array => [$record->message, $record->context], $this->log->getRecords()));
    }
}
