<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure;

use App\Account\Application\Port\IdentityProvider;
use App\Library\Application\Port\AudioFeatureProvider;
use App\Library\Application\Port\MusicSource;
use App\Playback\Application\Port\Player;
use App\Shared\Infrastructure\SourceAdapters;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ServiceLocator;

final class SourceAdaptersTest extends TestCase
{
    #[Test]
    public function fake_hands_out_the_fake_adapters_and_a_provider(): void
    {
        $musicSource = self::createStub(MusicSource::class);
        $player = self::createStub(Player::class);
        $identity = self::createStub(IdentityProvider::class);
        $provider = self::createStub(AudioFeatureProvider::class);
        $adapters = new SourceAdapters('fake', new ServiceLocator([
            'fake.music_source' => static fn () => $musicSource,
            'fake.player' => static fn () => $player,
            'fake.identity_provider' => static fn () => $identity,
            'fake.audio_feature_provider' => static fn () => $provider,
            'spotify.music_source' => static fn () => self::createStub(MusicSource::class),
        ]));

        self::assertSame($musicSource, $adapters->musicSource());
        self::assertSame($player, $adapters->player());
        self::assertSame($identity, $adapters->identityProvider());
        self::assertSame($provider, $adapters->audioFeatureProvider());
        self::assertTrue($adapters->isFake());
    }

    #[Test]
    public function spotify_hands_out_its_own_adapters_and_no_provider(): void
    {
        $musicSource = self::createStub(MusicSource::class);
        $adapters = new SourceAdapters('spotify', new ServiceLocator([
            'spotify.music_source' => static fn () => $musicSource,
            'fake.audio_feature_provider' => static fn () => self::createStub(AudioFeatureProvider::class),
        ]));

        self::assertSame($musicSource, $adapters->musicSource());
        self::assertNull($adapters->audioFeatureProvider());
        self::assertFalse($adapters->isFake());
    }

    #[Test]
    public function a_port_without_an_adapter_is_refused(): void
    {
        $adapters = new SourceAdapters('spotify', new ServiceLocator([]));

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('No player adapter for the source spotify yet.');

        $adapters->player();
    }

    #[Test]
    public function any_other_source_is_refused(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('FLOWKEY_SOURCE is fake or spotify, got "deezer".');

        new SourceAdapters('deezer', new ServiceLocator([]));
    }
}
