<?php

declare(strict_types=1);

namespace App\Tests\Unit\Library\Domain;

use App\Library\Domain\BpmFactor;
use App\Library\Domain\InvalidValue;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class BpmFactorTest extends TestCase
{
    #[Test]
    public function half_and_double_are_the_only_corrections(): void
    {
        self::assertSame(BpmFactor::Half, BpmFactor::fromNumber(0.5));
        self::assertSame(BpmFactor::Double, BpmFactor::fromNumber(2.0));
        self::assertSame(0.5, BpmFactor::Half->number());
        self::assertSame(2.0, BpmFactor::Double->number());
    }

    #[Test]
    public function no_correction_is_factor_one(): void
    {
        self::assertSame(1.0, BpmFactor::NONE);
    }

    #[Test]
    #[DataProvider('noCorrections')]
    public function anything_else_is_no_correction(float $number): void
    {
        $this->expectException(InvalidValue::class);
        $this->expectExceptionMessage(\sprintf('A BPM correction is 0.5 or 2, got %s.', $number));

        BpmFactor::fromNumber($number);
    }

    /** @return iterable<string, array{float}> */
    public static function noCorrections(): iterable
    {
        yield 'one, which is no correction' => [1.0];
        yield 'a third' => [3.0];
        yield 'a quarter' => [0.25];
        yield 'zero' => [0.0];
    }
}
