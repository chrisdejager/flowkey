<?php

declare(strict_types=1);

namespace App\Tests\Unit\Library\Application\Port;

use App\Library\Application\Port\AudioFeatures;
use App\Library\Application\Port\FoundFeatures;
use App\Library\Domain\Bpm;
use App\Library\Domain\CamelotKey;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class FoundFeaturesTest extends TestCase
{
    #[Test]
    public function a_value_comes_with_its_origin_and_only_a_value_has_one(): void
    {
        $key = CamelotKey::fromString('8A');
        $bpm = new Bpm(112.0);
        self::assertTrue(new FoundFeatures($key, 'fake', $bpm, 'fake')->complete());
        self::assertFalse(new FoundFeatures($key, 'fake', null, null)->complete());
        self::assertFalse(new FoundFeatures(null, null, $bpm, 'fake')->complete());

        foreach ([[null, null, null, null], [$key, null, null, null], [null, 'fake', null, null], [null, null, $bpm, null], [null, null, null, 'fake']] as [$k, $ko, $b, $bo]) {
            try {
                new FoundFeatures($k, $ko, $b, $bo);
                self::fail('refused');
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    #[Test]
    public function another_source_fills_in_only_what_is_missing(): void
    {
        $keyOnly = FoundFeatures::from(new AudioFeatures(CamelotKey::fromString('8A'), null), 'first');
        $bpmOnly = FoundFeatures::from(new AudioFeatures(null, new Bpm(99.0)), 'first');
        $other = new AudioFeatures(CamelotKey::fromString('9B'), new Bpm(120.0));

        self::assertEquals(new FoundFeatures(CamelotKey::fromString('8A'), 'first', new Bpm(120.0), 'second'), $keyOnly->withMissingFrom($other, 'second'));
        self::assertEquals(new FoundFeatures(CamelotKey::fromString('9B'), 'second', new Bpm(99.0), 'first'), $bpmOnly->withMissingFrom($other, 'second'));
    }
}
