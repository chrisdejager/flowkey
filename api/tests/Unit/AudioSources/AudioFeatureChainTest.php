<?php

declare(strict_types=1);

namespace App\Tests\Unit\AudioSources;

use App\AudioSources\AudioFeatureChain;
use App\AudioSources\AudioSource;
use App\AudioSources\LookupField;
use App\AudioSources\SourceAnswer;
use App\AudioSources\SourceSettings;
use App\Library\Application\Port\AudioFeatures;
use App\Library\Application\Port\FoundFeatures;
use App\Library\Application\Port\RecordingLookup;
use App\Library\Domain\Bpm;
use App\Library\Domain\CamelotKey;
use App\Library\Domain\RecordingId;
use App\Library\Domain\Source;
use App\Library\Domain\TrackReference;
use App\Tests\Support\ScriptedAudioSource;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class AudioFeatureChainTest extends TestCase
{
    #[Test]
    public function one_source_s_answer_passes_through_with_its_origin(): void
    {
        $source = self::source('fake', ['t1' => self::features('8A', 112.0), 't2' => self::features('8A', null)]);

        $answer = new AudioFeatureChain([$source])->lookup([self::recording('1'), self::recording('2'), self::recording('3')]);

        self::assertEquals([
            self::id('1') => new FoundFeatures(CamelotKey::fromString('8A'), 'fake', new Bpm(112.0), 'fake'),
            self::id('2') => new FoundFeatures(CamelotKey::fromString('8A'), 'fake', null, null),
        ], $answer->found);
        self::assertSame([self::id('3') => 'fake'], $answer->notFound);
    }

    #[Test]
    public function a_later_source_gets_only_what_is_still_missing_and_never_overwrites_a_value(): void
    {
        $first = self::source('first', ['t1' => self::features('8A', 112.0), 't2' => self::features('8A', null)]);
        $second = self::source('second', ['t2' => self::features('9B', 120.0), 't3' => self::features(null, 99.0)]);

        $answer = new AudioFeatureChain([$first, $second])->lookup([self::recording('1'), self::recording('2'), self::recording('3')]);

        self::assertSame([['t1', 't2', 't3']], $first->asked);
        self::assertSame([['t2', 't3']], $second->asked, 'the first found the key and BPM of 1');
        self::assertEquals([
            self::id('1') => new FoundFeatures(CamelotKey::fromString('8A'), 'first', new Bpm(112.0), 'first'),
            self::id('2') => new FoundFeatures(CamelotKey::fromString('8A'), 'first', new Bpm(120.0), 'second'),
            self::id('3') => new FoundFeatures(null, null, new Bpm(99.0), 'second'),
        ], $answer->found);
        self::assertSame([], $answer->notFound);
    }

    #[Test]
    public function a_recording_is_not_found_only_when_every_source_that_can_take_it_said_no(): void
    {
        $first = self::source('first', []);
        $second = self::source('second', [], [LookupField::isrc()]);

        $answer = new AudioFeatureChain([$first, $second])->lookup([self::recording('1', 'ISRC1'), self::recording('2')]);

        self::assertSame([['t1']], $second->asked, 'without an ISRC, 2 is not for the second');
        self::assertSame([self::id('1') => 'first,second', self::id('2') => 'first'], $answer->notFound);
        self::assertSame([], $answer->found);
    }

    #[Test]
    public function a_source_that_finds_neither_key_nor_bpm_said_no(): void
    {
        $first = self::source('first', ['t1' => self::features(null, null), 't2' => self::features(null, null)]);
        $second = self::source('second', ['t2' => self::features('8A', null)]);

        $answer = new AudioFeatureChain([$first, $second])->lookup([self::recording('1'), self::recording('2')]);

        self::assertSame([['t1', 't2']], $second->asked);
        self::assertSame([self::id('1') => 'first,second'], $answer->notFound);
        self::assertEquals([self::id('2') => new FoundFeatures(CamelotKey::fromString('8A'), 'second', null, null)], $answer->found);
    }

    #[Test]
    public function a_recording_no_source_can_take_is_not_found_and_asked_of_none(): void
    {
        $source = self::source('fake', ['t1' => self::features('8A', 112.0)], [LookupField::referenceIn(Source::Fake)]);

        $answer = new AudioFeatureChain([$source])->lookup([self::recording('1', source: Source::Spotify)]);

        self::assertSame([], $source->asked);
        self::assertSame([self::id('1') => AudioFeatureChain::NO_SOURCE], $answer->notFound);
    }

    #[Test]
    public function each_source_is_asked_in_its_own_batches(): void
    {
        $source = self::source('fake', [], batchSize: 2);

        new AudioFeatureChain([$source])->lookup([self::recording('1'), self::recording('2'), self::recording('3')]);

        self::assertSame([['t1', 't2'], ['t3']], $source->asked);
    }

    #[Test]
    public function a_source_that_leaves_a_recording_unanswered_is_refused(): void
    {
        $source = new readonly class implements AudioSource {
            public function name(): string
            {
                return 'broken';
            }

            public function settings(): SourceSettings
            {
                return new SourceSettings([LookupField::artistAndTitle()], 10);
            }

            public function lookup(array $recordings): SourceAnswer
            {
                return new SourceAnswer([], []);
            }
        };

        $this->expectExceptionMessage('The key/BPM source broken left recording '.self::id('1').' unanswered.');

        new AudioFeatureChain([$source])->lookup([self::recording('1')]);
    }

    /**
     * @param array<string, AudioFeatures> $found by the recording's number
     * @param list<LookupField>|null       $needs
     */
    private static function source(string $name, array $found, ?array $needs = null, int $batchSize = 10): ScriptedAudioSource
    {
        return new ScriptedAudioSource($name, $found, $needs, $batchSize);
    }

    private static function features(?string $key, ?float $bpm): AudioFeatures
    {
        return new AudioFeatures(null === $key ? null : CamelotKey::fromString($key), null === $bpm ? null : new Bpm($bpm));
    }

    /** Recording number $n, titled t$n. */
    private static function recording(string $n, ?string $isrc = null, Source $source = Source::Fake): RecordingLookup
    {
        return new RecordingLookup(RecordingId::fromString(self::id($n)), new TrackReference($source, 't'.$n), $isrc, 't'.$n, ['Ilse Dun'], 200_000);
    }

    private static function id(string $n): string
    {
        return '019ab0c0-3333-7000-8000-00000000000'.$n;
    }
}
