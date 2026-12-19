<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure;

use App\Account\Application\Port\IdentityProvider;
use App\Library\Application\Port\AudioFeatureProvider;
use App\Library\Application\Port\MusicSource;
use App\Playback\Application\Port\Player;
use Psr\Container\ContainerInterface;

/**
 * Hands out the adapters of the source this environment runs on (FLOWKEY_SOURCE): `fake` everywhere but main,
 * `spotify` on main. Chosen at runtime, not when the container is compiled, because the prod image is built before
 * it knows where it runs. The locator holds the adapters as `<source>.<port>` (config/services.yaml).
 */
final readonly class SourceAdapters
{
    public const array SOURCES = ['fake', 'spotify'];

    public function __construct(private string $source, private ContainerInterface $locator)
    {
        if (!\in_array($source, self::SOURCES, true)) {
            throw new \InvalidArgumentException(\sprintf('FLOWKEY_SOURCE is fake or spotify, got "%s".', $source));
        }
    }

    public function musicSource(): MusicSource
    {
        return $this->adapter('music_source', MusicSource::class);
    }

    public function player(): Player
    {
        return $this->adapter('player', Player::class);
    }

    public function identityProvider(): IdentityProvider
    {
        return $this->adapter('identity_provider', IdentityProvider::class);
    }

    /** Null where no key/BPM provider is wired: the sync then fills nothing (one-way door 4). */
    public function audioFeatureProvider(): ?AudioFeatureProvider
    {
        $id = $this->source.'.audio_feature_provider';

        return $this->locator->has($id) ? $this->adapter('audio_feature_provider', AudioFeatureProvider::class) : null;
    }

    /** Whether this environment runs on the fake source: test data, and the banner that says so. */
    public function isFake(): bool
    {
        return 'fake' === $this->source;
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $port
     *
     * @return T
     */
    private function adapter(string $name, string $port): object
    {
        $id = $this->source.'.'.$name;
        if (!$this->locator->has($id)) {
            throw new \LogicException(\sprintf('No %s adapter for the source %s yet.', $name, $this->source));
        }
        $adapter = $this->locator->get($id);
        \assert($adapter instanceof $port);

        return $adapter;
    }
}
