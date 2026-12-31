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
use App\Library\Infrastructure\Fake\FakeAudioSource;
use App\Library\Infrastructure\Fake\FakeSourceState;
use App\Library\Infrastructure\Fake\InMemoryFakeSourceStore;
use App\Tests\Support\FakeSource;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class FakeAudioSourceTest extends TestCase
{
    #[Test]
    public function hands_out_the_key_and_bpm_of_the_fake_tracks_and_says_no_to_what_it_does_not_know(): void
    {
        $store = new InMemoryFakeSourceStore();
        $store->save(new FakeSourceState([], [
            FakeSource::track('copper', '8A', 112.11),
            FakeSource::track('half', '8A', null),
            FakeSource::track('tempo', null, 99.0),
            FakeSource::track('unknown', null, null),
        ]));
        $source = new FakeAudioSource($store);

        $answer = $source->lookup([self::lookup('1', 'copper'), self::lookup('2', 'half'), self::lookup('3', 'tempo'), self::lookup('4', 'unknown')]);

        self::assertSame('fake', $source->name());
        self::assertEquals([
            self::id('1') => new AudioFeatures(CamelotKey::fromString('8A'), new Bpm(112.11)),
            self::id('2') => new AudioFeatures(CamelotKey::fromString('8A'), null),
            self::id('3') => new AudioFeatures(null, new Bpm(99.0)),
        ], $answer->found);
        self::assertEquals([RecordingId::fromString(self::id('4'))], $answer->notFound);
    }

    #[Test]
    public function it_takes_only_recordings_of_the_fake_source_fifty_at_a_time(): void
    {
        $settings = new FakeAudioSource(new InMemoryFakeSourceStore())->settings();

        self::assertTrue($settings->takes(self::lookup('1', 'copper')));
        self::assertFalse($settings->takes(self::lookup('1', 'copper', Source::Spotify)));
        self::assertSame(50, $settings->batchSize);
    }

    private static function lookup(string $n, string $track, Source $source = Source::Fake): RecordingLookup
    {
        return new RecordingLookup(RecordingId::fromString(self::id($n)), new TrackReference($source, $track), null, $track, ['Ilse Dun'], 200_000);
    }

    private static function id(string $n): string
    {
        return '019ab0c0-3333-7000-8000-00000000000'.$n;
    }
}
