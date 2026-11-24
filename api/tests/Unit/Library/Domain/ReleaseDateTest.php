<?php

declare(strict_types=1);

namespace App\Tests\Unit\Library\Domain;

use App\Library\Domain\InvalidValue;
use App\Library\Domain\ReleaseDate;
use App\Library\Domain\ReleasePrecision;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ReleaseDateTest extends TestCase
{
    #[Test]
    public function parses_year_month_and_day_with_precision(): void
    {
        $year = ReleaseDate::fromSourceString('2019');
        $month = ReleaseDate::fromSourceString('2019-03');
        $day = ReleaseDate::fromSourceString('2019-03-15');

        self::assertSame([ReleasePrecision::Year, '2019-01-01', 2019, '2019'], [$year->precision, $year->date(), $year->year(), $year->toSourceString()]);
        self::assertSame([ReleasePrecision::Month, '2019-03-01', 2019, '2019-03'], [$month->precision, $month->date(), $month->year(), $month->toSourceString()]);
        self::assertSame([ReleasePrecision::Day, '2019-03-15', 2019, '2019-03-15'], [$day->precision, $day->date(), $day->year(), $day->toSourceString()]);
    }

    #[Test]
    public function year_sorts_before_a_later_day_of_that_year(): void
    {
        $year = ReleaseDate::fromSourceString('2019');
        $later = ReleaseDate::fromSourceString('2019-03-15');

        self::assertSame(-1, $year->compareTo($later));
        self::assertSame(1, $later->compareTo($year));
        self::assertSame(0, $year->compareTo(ReleaseDate::fromSourceString('2019-01-01')));
    }

    #[Test]
    public function is_rebuilt_from_a_stored_date_and_precision(): void
    {
        self::assertEquals(ReleaseDate::fromSourceString('2021-07'), ReleaseDate::fromStored('2021-07-01', ReleasePrecision::Month));
        self::assertEquals(ReleaseDate::fromSourceString('2008'), ReleaseDate::fromStored('2008-01-01', ReleasePrecision::Year));
        self::assertEquals(ReleaseDate::fromSourceString('2021-11-05'), ReleaseDate::fromStored('2021-11-05', ReleasePrecision::Day));
    }

    #[Test]
    #[DataProvider('otherFormats')]
    public function rejects_other_formats(string $raw): void
    {
        $this->expectException(InvalidValue::class);
        $this->expectExceptionMessage(\sprintf('A release date is YYYY, YYYY-MM or YYYY-MM-DD, got "%s".', $raw));

        ReleaseDate::fromSourceString($raw);
    }

    /** @return iterable<array{string}> */
    public static function otherFormats(): iterable
    {
        yield [''];
        yield ['19'];
        yield ['2019-3'];
        yield ['2019-13'];
        yield ['2019-00'];
        yield ['2019-02-30'];
        yield ['2019-03-15T00:00'];
        yield [' 2019'];
        yield ["2019\n"];
        yield ['0000'];
    }
}
