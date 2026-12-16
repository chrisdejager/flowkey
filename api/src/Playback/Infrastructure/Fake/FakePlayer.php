<?php

declare(strict_types=1);

namespace App\Playback\Infrastructure\Fake;

use App\Playback\Application\Port\NoActiveDevice;
use App\Playback\Application\Port\Player;
use App\Playback\Domain\PlaylistContext;
use App\Playback\Domain\PositionMs;
use App\Playback\Domain\TrackReference;
use Psr\Log\LoggerInterface;

/**
 * The player of phase 1: plays nothing, logs every command at info (fake_player.*), so a session's log shows exactly
 * what Spotify would have received. Without an active device (FAKE_PLAYER_ACTIVE_DEVICE=false) every command is
 * refused like Spotify's 404 NO_ACTIVE_DEVICE.
 */
final class FakePlayer implements Player
{
    /** @var list<string> the commands that were played, for tests */
    private array $commands = [];

    private ?PlaylistContext $playedIn = null;

    public function __construct(private readonly LoggerInterface $logger, private bool $activeDevice)
    {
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

    public function play(TrackReference $track, PositionMs $at, ?PlaylistContext $in = null): void
    {
        $this->accept('play', ['source' => $track->source, 'reference' => $track->externalId, 'position_ms' => $at->value, 'playlist' => $in?->externalId]);
        $this->playedIn = $in;
    }

    public function pause(): void
    {
        $this->accept('pause', []);
    }

    public function seek(PositionMs $to): void
    {
        $this->accept('seek', ['position_ms' => $to->value]);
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
}
