<?php

declare(strict_types=1);

namespace App\Spotify;

use App\Shared\Application\SourceBusy;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * "Spotify blocks Flowkey until …", shared by every process: Spotify's rate limit is per app, not per user, so a 429
 * the worker meets blocks her actions in the php container too. A 429 with a Retry-After stores the moment it names in
 * the pool `spotify.block_cache` (config/packages/cache.yaml: the doctrine_dbal adapter, table cache_items, made by a
 * migration); until then SpotifyApi sends nothing (check), so Flowkey's own calls never make a block longer. The
 * stored moment leaves the pool when it has passed. A shorter block never ends a longer one.
 */
final readonly class SpotifyBlock
{
    public const string KEY = 'spotify_blocked_until';

    public function __construct(private CacheItemPoolInterface $spotifyBlockCache, private ClockInterface $clock, private LoggerInterface $logger)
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
            (int) ceil((float) $until->format('U.u') - (float) $this->clock->now()->format('U.u')),
            \sprintf('Spotify blocks Flowkey until %s: %s is not sent.', $until->format(\DATE_ATOM), $call),
            retryAt: $until,
        );
    }

    /** After every answer: a 429 with a Retry-After of at least a second blocks every call until that moment. */
    public function answered(ResponseInterface $response): void
    {
        $seconds = SpotifyBusy::retryAfter($response);
        if (429 !== $response->getStatusCode() || null === $seconds || $seconds < 1) {
            return;
        }
        $until = $this->clock->now()->modify(\sprintf('+%d seconds', $seconds));
        $current = $this->until();
        if (null !== $current && $current >= $until) {
            return;
        }
        $this->spotifyBlockCache->save($this->spotifyBlockCache->getItem(self::KEY)->set($until)->expiresAt($until));
        $this->logger->info('spotify.blocked', ['until' => $until->format(\DATE_ATOM), 'retry_after' => $seconds]);
    }

    /** The end of the block while it lasts, else null. */
    private function until(): ?\DateTimeImmutable
    {
        $until = $this->spotifyBlockCache->getItem(self::KEY)->get();

        return $until instanceof \DateTimeImmutable && $until > $this->clock->now() ? $until : null;
    }
}
