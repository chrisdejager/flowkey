<?php

declare(strict_types=1);

namespace App\Spotify;

use App\Shared\Application\SourceBusy;
use App\Shared\Infrastructure\CallBudget;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * "Spotify blocks Flowkey until …", shared by every process: Spotify's rate limit is per app, not per user, so a 429
 * the worker meets blocks the DJ's actions in the php container too. A 429 stores the moment it names (its Retry-After,
 * or 30 s when it names none) in the pool `spotify.block_cache` (config/packages/cache.yaml: the doctrine_dbal adapter,
 * table cache_items, made by a migration); until then SpotifyApi sends nothing (check), so Flowkey's own calls never
 * make a block longer. Once the moment has passed the pool no longer hands it out (its row stays until the next block
 * replaces it). A shorter block does not end a longer one; the read and the save are not atomic, so two 429s at the
 * same moment in php and the worker can, at worst, let the shorter win: one call too early. The log line of a block says
 * how many calls Flowkey sent in the last 24 hours (CallBudget): Spotify's quota is per 24 hours, so that is the quota.
 */
final readonly class SpotifyBlock
{
    public const string KEY = 'spotify_blocked_until';

    public function __construct(private CacheItemPoolInterface $spotifyBlockCache, private ClockInterface $clock, private LoggerInterface $logger,
        private CallBudget $budget)
    {
    }

    /**
     * @param string $call the call that would go, for the log: GET /v1/me/playlists
     *
     * @throws SourceBusy while Spotify blocks Flowkey, with the seconds left and the moment it ends
     */
    public function check(string $call): void
    {
        $until = $this->until();
        if (null === $until) {
            return;
        }
        $this->logger->info('spotify.call_skipped', ['call' => $call, 'blocked_until' => $until->format(\DATE_ATOM)]);

        throw new SourceBusy(
            $until->getTimestamp() - $this->clock->now()->getTimestamp(), // rounded up: $until is a whole second (answered)
            \sprintf('Spotify blocks Flowkey until %s: %s is not sent.', $until->format(\DATE_ATOM), $call),
            retryAt: $until,
        );
    }

    /**
     * After every answer: a 429 blocks every call for the wait it names (SpotifyBusy::rateLimitWait: its Retry-After,
     * else Spotify's 30-second window), until a whole second.
     */
    public function answered(ResponseInterface $response): void
    {
        if (429 !== $response->getStatusCode()) {
            return;
        }
        [$seconds, $default] = SpotifyBusy::rateLimitWait($response);
        $until = SpotifyBusy::momentAfter($this->clock->now(), $seconds);
        $current = $this->until();
        if (null !== $current && $current >= $until) {
            return;
        }
        $this->spotifyBlockCache->save($this->spotifyBlockCache->getItem(self::KEY)->set($until)->expiresAt($until));
        $this->logger->info('spotify.blocked', ['until' => $until->format(\DATE_ATOM), 'seconds' => $seconds, 'default' => $default,
            'calls_in_window' => $this->budget->callsInWindow()]);
    }

    /** The end of the block while it lasts, else null. */
    private function until(): ?\DateTimeImmutable
    {
        $until = $this->spotifyBlockCache->getItem(self::KEY)->get();

        return $until instanceof \DateTimeImmutable && $until > $this->clock->now() ? $until : null;
    }
}
