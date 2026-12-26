<?php

declare(strict_types=1);

namespace App\Playback\Infrastructure\Fake;

use App\Playback\Domain\PlaylistContext;
use App\Playback\Domain\TrackReference;

/**
 * What the fake player was told last, for one user: the track and the playlist it plays in (no track: she only chose a
 * device), where it was at a moment (milliseconds since the epoch), playing or paused, and the device it plays on.
 * While it plays, the position counts on with the clock.
 * Stored as a plain array with its version: an entry outlives deploys, so one of another version (or anything else)
 * reads as nothing played instead of failing.
 */
final readonly class FakePlayerState
{
    /** Bump it whenever the stored array changes. */
    private const int VERSION = 2;

    public function __construct(
        public ?TrackReference $track,
        public ?PlaylistContext $in,
        public int $positionMs,
        public int $atMs,
        public bool $playing,
        public string $deviceId,
    ) {
    }

    /** Nothing played yet, on that device: the next play goes there. */
    public static function nothingOn(string $deviceId): self
    {
        return new self(null, null, 0, 0, false, $deviceId);
    }

    /** @return array{version: int, track: array{source: string, id: string}|null, in: array{source: string, id: string}|null, positionMs: int, atMs: int, playing: bool, deviceId: string} */
    public function toArray(): array
    {
        return [
            'version' => self::VERSION,
            'track' => null === $this->track ? null : ['source' => $this->track->source, 'id' => $this->track->externalId],
            'in' => null === $this->in ? null : ['source' => $this->in->source, 'id' => $this->in->externalId],
            'positionMs' => $this->positionMs,
            'atMs' => $this->atMs,
            'playing' => $this->playing,
            'deviceId' => $this->deviceId,
        ];
    }

    /** What toArray() stored, or null for anything else: nothing stored, another version, an old object. */
    public static function fromArray(mixed $stored): ?self
    {
        if (!\is_array($stored) || self::VERSION !== ($stored['version'] ?? null)) {
            return null;
        }
        /** @var array{track: array{source: string, id: string}|null, in: array{source: string, id: string}|null, positionMs: int, atMs: int, playing: bool, deviceId: string} $stored */
        ['track' => $track, 'in' => $in] = $stored;

        return new self(null === $track ? null : new TrackReference($track['source'], $track['id']), null === $in ? null : new PlaylistContext($in['source'], $in['id']),
            $stored['positionMs'], $stored['atMs'], $stored['playing'], $stored['deviceId']);
    }

    public function positionAt(int $nowMs): int
    {
        return $this->playing ? $this->positionMs + $nowMs - $this->atMs : $this->positionMs;
    }

    public function pausedAt(int $nowMs): self
    {
        return new self($this->track, $this->in, $this->positionAt($nowMs), $nowMs, false, $this->deviceId);
    }

    /** Playing again from where it is; while it plays already, it plays on without a jump. */
    public function resumedAt(int $nowMs): self
    {
        return new self($this->track, $this->in, $this->positionAt($nowMs), $nowMs, true, $this->deviceId);
    }

    public function movedTo(int $positionMs, int $nowMs): self
    {
        return new self($this->track, $this->in, $positionMs, $nowMs, $this->playing, $this->deviceId);
    }

    /** The same, playing or paused as it was, on another device. */
    public function on(string $deviceId): self
    {
        return new self($this->track, $this->in, $this->positionMs, $this->atMs, $this->playing, $deviceId);
    }
}
