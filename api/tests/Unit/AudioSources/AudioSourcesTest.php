<?php

declare(strict_types=1);

namespace App\Tests\Unit\AudioSources;

use App\AudioSources\AudioFeatureChain;
use App\AudioSources\AudioSource;
use App\AudioSources\AudioSources;
use App\Library\Application\Port\RecordingLookup;
use App\Library\Domain\RecordingId;
use App\Library\Domain\Source;
use App\Library\Domain\TrackReference;
use App\Tests\Support\ScriptedAudioSource;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ServiceLocator;

final class AudioSourcesTest extends TestCase
{
    #[Test]
    public function the_chain_asks_the_enabled_sources_in_the_order_of_the_setting(): void
    {
        $chain = new AudioSources(' second ,, fake,', 'fake', self::locator())->chain();

        self::assertInstanceOf(AudioFeatureChain::class, $chain);
        self::assertSame([self::id() => 'second,fake'], $chain->lookup([self::recording()])->notFound);
    }

    #[Test]
    public function no_enabled_source_is_no_chain(): void
    {
        self::assertNull(new AudioSources('', 'fake', self::locator())->chain());
        self::assertNull(new AudioSources(' , ', 'fake', self::locator())->chain());
    }

    #[Test]
    public function the_fake_source_is_left_out_on_a_real_music_source(): void
    {
        self::assertNull(new AudioSources('fake', 'spotify', self::locator())->chain(), 'their real tracks are never marked not found by the fake');

        $chain = new AudioSources('fake,second', 'spotify', self::locator())->chain();
        self::assertInstanceOf(AudioFeatureChain::class, $chain);
        self::assertSame([self::id() => 'second'], $chain->lookup([self::recording()])->notFound);
    }

    /** @return iterable<string, array{string, string}> */
    public static function invalid(): iterable
    {
        yield 'unknown' => ['fake,deezer', 'FLOWKEY_AUDIO_SOURCES names "deezer", which is no key/BPM source.'];
        yield 'twice' => ['fake,second,fake', 'FLOWKEY_AUDIO_SOURCES names "fake" twice.'];
    }

    #[Test]
    #[DataProvider('invalid')]
    public function a_setting_with_a_source_that_does_not_exist_or_twice_is_refused(string $enabled, string $message): void
    {
        $this->expectExceptionMessage($message);

        new AudioSources($enabled, 'fake', self::locator());
    }

    /** @return ServiceLocator<AudioSource> two sources that know nothing */
    private static function locator(): ServiceLocator
    {
        return new ServiceLocator(['fake' => static fn (): AudioSource => new ScriptedAudioSource('fake'), 'second' => static fn (): AudioSource => new ScriptedAudioSource('second')]);
    }

    private static function recording(): RecordingLookup
    {
        return new RecordingLookup(RecordingId::fromString(self::id()), new TrackReference(Source::Fake, 'copper'), null, 'Copper', ['Ilse Dun'], 200_000);
    }

    private static function id(): string
    {
        return '019ab0c0-3333-7000-8000-000000000001';
    }
}
