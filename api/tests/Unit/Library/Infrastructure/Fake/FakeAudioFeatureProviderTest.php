<?php

declare(strict_types=1);

namespace App\Tests\Unit\Library\Infrastructure\Fake;

use App\Library\Application\Port\AudioFeatures;
use App\Library\Application\Port\RecordingLookup;
use App\Library\Domain\Bpm;
use App\Library\Domain\CamelotKey;
use App\Library\Domain\RecordingId;
use App\Library\Domain\Source;
use App\Library\Domain\TrackReference;
use App\Library\Infrastructure\Fake\FakeAudioFeatureProvider;
use App\Library\Infrastructure\Fake\FakeSourceState;
use App\Library\Infrastructure\Fake\InMemoryFakeSourceStore;
use App\Tests\Support\FakeSource;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class FakeAudioFeatureProviderTest extends TestCase
{
    #[Test]
    public function hands_out_the_key_and_bpm_of_the_fake_tracks_and_leaves_out_what_it_does_not_know(): void
    {
        $store = new InMemoryFakeSourceStore();
        $store->save(new FakeSourceState([], [
            FakeSource::track('copper', '8A', 112.11),
            FakeSource::track('half', '8A', null),
            FakeSource::track('tempo', null, 99.0),
            FakeSource::track('unknown', null, null),
        ]));
        $provider = new FakeAudioFeatureProvider($store);

        $found = $provider->lookup([
            self::lookup('1', 'copper'), self::lookup('5', 'copper', Source::Spotify), self::lookup('2', 'half'), self::lookup('3', 'tempo'),
            self::lookup('4', 'unknown'),
        ]);

        self::assertSame('fake', $provider->name());
        self::assertEquals([
            self::id('1') => new AudioFeatures(CamelotKey::fromString('8A'), new Bpm(112.11)),
            self::id('2') => new AudioFeatures(CamelotKey::fromString('8A'), null),
            self::id('3') => new AudioFeatures(null, new Bpm(99.0)),
        ], $found);
    }

    private static function lookup(string $n, string $track, Source $source = Source::Fake): RecordingLookup
    {
        return new RecordingLookup(RecordingId::fromString(self::id($n)), new TrackReference($source, $track), null, $track, ['Ilse Dun']);
    }

    private static function id(string $n): string
    {
        return '019ab0c0-3333-7000-8000-00000000000'.$n;
    }
}
