<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure;

use Symfony\Component\Clock\ClockInterface;

/**
 * Keeps at least $intervalMs between two calls to a music source from this process. SpotifyApi's pacer
 * (SPOTIFY_CALL_INTERVAL_MS): a library read of 10,000 playlists sent its calls back to back and Spotify blocked the
 * whole app; set on the worker only (1000 ms), 0 in the php container, so the DJ's actions stay quick, and in tests.
 * The fake source has one too (FAKE_SOURCE_CALL_INTERVAL_MS, FakeMusicSource): 0 but in `make e2e`. It waits on the
 * clock (ClockInterface::sleep), so a test's clock moves on instead. A handled stop signal can end the wait early: at
 * worst one call goes a little sooner.
 */
final class CallPacer
{
    /** When the last call went, in seconds since the epoch; before the first, long enough ago for any interval. */
    private float $lastCall = -\INF;

    public function __construct(private readonly ClockInterface $clock, private readonly int $intervalMs)
    {
    }

    /** Right before a call: waits for the rest of the interval since the last call, if any. True when it waited. */
    public function pace(): bool
    {
        $wait = $this->lastCall + $this->intervalMs / 1000 - $this->seconds();
        if ($wait > 0) {
            $this->clock->sleep($wait);
        }
        $this->lastCall = $this->seconds();

        return $wait > 0;
    }

    private function seconds(): float
    {
        return (float) $this->clock->now()->format('U.u');
    }
}
