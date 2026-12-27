<?php

declare(strict_types=1);

namespace App\Tests\Unit\Playback\Domain;

use App\Playback\Domain\InvalidValue;
use App\Playback\Domain\VolumePercent;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class VolumePercentTest extends TestCase
{
    #[Test]
    public function a_volume_is_0_to_100(): void
    {
        self::assertSame(0, new VolumePercent(0)->value);
        self::assertSame(100, new VolumePercent(100)->value);
    }

    #[Test]
    #[DataProvider('outOfRange')]
    public function anything_else_is_invalid(int $value): void
    {
        $this->expectException(InvalidValue::class);

        new VolumePercent($value);
    }

    /** @return iterable<string, array{int}> */
    public static function outOfRange(): iterable
    {
        yield 'below 0' => [-1];
        yield 'above 100' => [101];
    }
}
