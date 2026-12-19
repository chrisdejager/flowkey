<?php

declare(strict_types=1);

namespace App\Spotify;

use Symfony\Component\Clock\ClockInterface;

/**
 * Keeps at least $intervalMs between two calls to Spotify from this process (SPOTIFY_CALL_INTERVAL_MS): a library read
 * of 10,000 playlists sent its calls back to back and Spotify blocked the whole app. Set on the worker only (1000 ms);
 * 0 in the php container, so her actions stay quick, and in tests. It waits on the clock (ClockInterface::sleep), so a
 * test's clock moves on instead. A handled stop signal can end the wait early: at worst one call goes a little sooner.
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
