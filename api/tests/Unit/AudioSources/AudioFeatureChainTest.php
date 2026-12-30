<?php

declare(strict_types=1);

namespace App\Tests\Unit\AudioSources;

use App\AudioSources\AudioFeatureChain;
use App\AudioSources\AudioSource;
use App\AudioSources\LookupField;
use App\AudioSources\SourceAnswer;
use App\AudioSources\SourceSettings;
use App\Library\Application\Port\AudioFeatures;
use App\Library\Application\Port\AudioSourceUnavailable;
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
        $source = self::source('fake', ['t1' => self::features('8A', 112.0), 't3' => self::features('9A', 113.0)], batchSize: 2);

        $answer = new AudioFeatureChain([$source])->lookup([self::recording('1'), self::recording('2'), self::recording('3'), self::recording('4')]);

        self::assertSame([['t1', 't2'], ['t3', 't4']], $source->asked);
        self::assertSame([self::id('1'), self::id('3')], array_keys($answer->found), 'of every batch');
        self::assertSame([self::id('2') => 'fake', self::id('4') => 'fake'], $answer->notFound);
        self::assertNull($answer->stopped);
    }

    #[Test]
    public function a_source_that_stops_keeps_what_it_answered_and_leaves_the_rest_unasked(): void
    {
        $stopped = self::unavailable('fake');
        $source = new ScriptedAudioSource('fake', ['t1' => self::features('8A', 112.0), 't4' => self::features('9A', 113.0)], batchSize: 3, stopsAt: 't3', stopped: $stopped);

        $answer = new AudioFeatureChain([$source])->lookup([self::recording('1'), self::recording('2'), self::recording('3'), self::recording('4')]);

        self::assertSame([['t1', 't2', 't3']], $source->asked, 'its next batch is not asked');
        self::assertSame([self::id('1')], array_keys($answer->found));
        self::assertSame([self::id('2') => 'fake'], $answer->notFound, 'neither 3 nor 4 is marked not found');
        self::assertSame($stopped, $answer->stopped);
    }

    #[Test]
    public function when_a_source_stops_a_later_one_still_completes_what_it_answered_and_is_not_asked_for_the_rest(): void
    {
        $stopped = self::unavailable('first');
        $first = new ScriptedAudioSource('first', ['t1' => self::features('8A', null)], stopsAt: 't3', stopped: $stopped);
        $second = self::source('second', ['t1' => self::features(null, 120.0), 't2' => self::features('9B', 99.0), 't3' => self::features('1A', 90.0)]);

        $answer = new AudioFeatureChain([$first, $second])->lookup([self::recording('1'), self::recording('2'), self::recording('3')]);

        self::assertSame([['t1', 't2']], $second->asked);
        self::assertEquals([
            self::id('1') => new FoundFeatures(CamelotKey::fromString('8A'), 'first', new Bpm(120.0), 'second'),
            self::id('2') => new FoundFeatures(CamelotKey::fromString('9B'), 'second', new Bpm(99.0), 'second'),
        ], $answer->found);
        self::assertSame([], $answer->notFound);
        self::assertSame($stopped, $answer->stopped);
    }

    #[Test]
    public function a_value_found_before_a_later_source_stops_is_looked_up_again_so_the_other_is_not_lost(): void
    {
        $stopped = self::unavailable('second');
        $first = self::source('first', ['t1' => self::features('8A', null), 't3' => self::features('8A', 112.0)]);
        $second = new ScriptedAudioSource('second', stopsAt: 't1', stopped: $stopped);

        $answer = new AudioFeatureChain([$first, $second])->lookup([self::recording('1'), self::recording('2'), self::recording('3')]);

        self::assertSame([['t1', 't2']], $second->asked);
        self::assertSame([self::id('3')], array_keys($answer->found), 'stored without its BPM, 1 would never be asked again');
        self::assertSame([], $answer->notFound, 'the second never said no to 2');
        self::assertSame($stopped, $answer->stopped);
    }

    #[Test]
    public function of_two_sources_that_stop_the_first_says_until_when(): void
    {
        $stopped = self::unavailable('first');
        $first = new ScriptedAudioSource('first', stopsAt: 't2', stopped: $stopped);
        $second = new ScriptedAudioSource('second', stopsAt: 't1', stopped: self::unavailable('second'));

        $answer = new AudioFeatureChain([$first, $second])->lookup([self::recording('1'), self::recording('2')]);

        self::assertSame([['t1']], $second->asked);
        self::assertSame([[], []], [$answer->found, $answer->notFound]);
        self::assertSame($stopped, $answer->stopped);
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

    private static function unavailable(string $source): AudioSourceUnavailable
    {
        return new AudioSourceUnavailable($source, true, new \DateTimeImmutable('2026-12-29T10:01:00+00:00'));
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
