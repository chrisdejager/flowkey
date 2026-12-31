<?php

declare(strict_types=1);

namespace App\Playback\Infrastructure\Fake;

use App\Playback\Application\Port\NoActiveDevice;
use App\Playback\Application\Port\Player;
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
use App\Shared\Application\ActingUser;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;

/**
 * The player of the fake source (tests, previews, the demo): plays nothing, logs every command at info
 * (fake_player.*), so a session's log shows exactly what Spotify would have received. It keeps what it was told per
 * user in a cache pool (FakePlayerState), because previews and the demo ask it across requests, so now() answers what
 * plays with the position counted on by the clock, and resume() goes on from where it paused. The pool is in the
 * database, so php and the worker (the demo's reset) share it. It names what plays as the fake source does ($catalog:
 * title, artists, duration of a track of the fake source, in the DJ's library or not; empty and 0 for one it does not
 * hold). It has three fixed devices: "Fake laptop" (a computer that takes a volume, where it plays until the DJ chooses
 * another), "Fake phone" (sets its own volume) and "Fake TV" (takes no commands); play-on moves what plays to another
 * one. The laptop keeps the volume the DJ sets; on the phone the volume is refused, as Spotify refuses it.
 * Without an active device (FAKE_PLAYER_ACTIVE_DEVICE=false) no Spotify app is open: it lists no device, every command
 * is refused like Spotify's 404 NO_ACTIVE_DEVICE, and nothing plays.
 */
final class FakePlayer implements Player
{
    public const string LAPTOP = 'fake-laptop';
    public const string PHONE = 'fake-phone';
    public const string TV = 'fake-tv';

    /** @var list<string> the commands that were played, for tests */
    private array $commands = [];

    private ?PlaylistContext $playedIn = null;

    public function __construct(
        private readonly LoggerInterface $logger,
        private bool $activeDevice,
        private readonly CacheItemPoolInterface $fakePlayerCache,
        private readonly ClockInterface $clock,
        private readonly ActingUser $acting,
        /** @var \Closure(string, string): (array{title: string, artists: list<string>, durationMs: int}|null) the fake source's catalog */
        private readonly \Closure $catalog,
    ) {
    }

    /** Tests: a device that appears or vanishes. */
    public function setActiveDevice(bool $active): void
    {
        $this->activeDevice = $active;
    }

    /** @return list<string> the names of the commands that were played, in order; refused ones are not in it */
    public function commands(): array
    {
        return $this->commands;
    }

    /** The playlist the last track played in; null when it played on its own (or nothing played). */
    public function playedIn(): ?PlaylistContext
    {
        return $this->playedIn;
    }

    /** The device it plays on (or the next play goes to): the laptop until the DJ chooses another. */
    public function deviceId(): string
    {
        return $this->current()->deviceId;
    }

    /** The demo's reset: every user's player forgets what it played. */
    public function forgetAll(): void
    {
        $this->fakePlayerCache->clear();
    }

    public function play(TrackReference $track, PositionMs $at, ?PlaylistContext $in = null): void
    {
        $this->accept('play', ['source' => $track->source, 'reference' => $track->externalId, 'position_ms' => $at->value, 'playlist' => $in?->externalId]);
        $this->playedIn = $in;
        $this->save($this->current()->played($track, $in, $at->value, $this->nowMs()));
    }

    public function pause(): void
    {
        $this->accept('pause', []);
        $state = $this->state();
        if (null !== $state) {
            $this->save($state->pausedAt($this->nowMs()));
        }
    }

    public function seek(PositionMs $to): void
    {
        $this->accept('seek', ['position_ms' => $to->value]);
        $state = $this->state();
        if (null !== $state) {
            $this->save($state->movedTo($to->value, $this->nowMs()));
        }
    }

    public function resume(): void
    {
        $this->accept('resume', []);
        $state = $this->state();
        if (null !== $state) {
            $this->save($state->resumedAt($this->nowMs()));
        }
    }

    public function now(): ?NowPlaying
    {
        $state = $this->activeDevice ? $this->state() : null;
        $track = $state?->track;
        if (null === $state || null === $track) {
            return null;
        }
        $named = ($this->catalog)($track->source, $track->externalId);
        $on = array_find($this->devices(), static fn (Device $device): bool => $device->active);

        return new NowPlaying(new PlayingItem($track, $named['title'] ?? '', $named['artists'] ?? [], $named['durationMs'] ?? 0),
            new PositionMs($state->positionAt($this->nowMs())), $state->playing, $state->in, device: $on);
    }

    public function devices(): array
    {
        if (!$this->activeDevice) {
            return [];
        }
        $current = $this->current();
        $active = $current->deviceId;

        return [
            new Device(self::LAPTOP, 'Fake laptop', DeviceKind::Computer, self::LAPTOP === $active, true, new VolumePercent($current->volume)),
            new Device(self::PHONE, 'Fake phone', DeviceKind::Phone, self::PHONE === $active, true, null),
            new Device(self::TV, 'Fake TV', DeviceKind::Tv, self::TV === $active, false, null),
        ];
    }

    /** Only to a device of its own that takes commands; what plays keeps playing or paused as it was. */
    public function playOn(string $deviceId): void
    {
        if (self::LAPTOP !== $deviceId && self::PHONE !== $deviceId) {
            $this->logger->info('fake_player.refused', ['command' => 'play_on', 'reason' => 'unknown_device', 'device' => $deviceId]);

            throw new UnknownDevice(\sprintf('The fake player has no device %s that takes commands.', $deviceId));
        }
        $this->accept('play_on', ['device' => $deviceId]);
        $this->save($this->current()->on($deviceId));
    }

    /** On the device it plays on, unless that one sets its own volume (the phone). */
    public function setVolume(VolumePercent $to): void
    {
        $on = array_find($this->devices(), static fn (Device $device): bool => $device->active);
        if (null !== $on && null === $on->volume) {
            $this->logger->info('fake_player.refused', ['command' => 'volume', 'reason' => 'volume_not_allowed']);

            throw new VolumeNotAllowed(\sprintf('%s sets its own volume.', $on->name));
        }
        $this->accept('volume', ['percent' => $to->value]);
        $this->save($this->current()->atVolume($to->value));
    }

    /** @param array<string, mixed> $context */
    private function accept(string $command, array $context): void
    {
        if (!$this->activeDevice) {
            $this->logger->info('fake_player.refused', ['command' => $command, 'reason' => 'no_active_device']);

            throw new NoActiveDevice('There is no active device.');
        }

        $this->commands[] = $command;
        $this->logger->info('fake_player.'.$command, $context);
    }

    private function state(): ?FakePlayerState
    {
        return FakePlayerState::fromArray($this->fakePlayerCache->getItem($this->key())->get());
    }

    /** What it was told, or nothing played yet on the laptop. */
    private function current(): FakePlayerState
    {
        return $this->state() ?? FakePlayerState::nothingOn(self::LAPTOP);
    }

    private function save(FakePlayerState $state): void
    {
        $this->fakePlayerCache->save($this->fakePlayerCache->getItem($this->key())->set($state->toArray()));
    }

    /** The DJ's user id: the pool is the fake player's own. */
    private function key(): string
    {
        return $this->acting->id()->toString();
    }

    private function nowMs(): int
    {
        return (int) $this->clock->now()->format('Uv');
    }
}
