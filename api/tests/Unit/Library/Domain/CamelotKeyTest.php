<?php

declare(strict_types=1);

namespace App\Tests\Unit\Library\Domain;

use App\Library\Domain\CamelotKey;
use App\Library\Domain\InvalidValue;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class CamelotKeyTest extends TestCase
{
    #[Test]
    public function neighbours_of_8A_are_8A_7A_9A_8B(): void
    {
        self::assertSame(['8A', '7A', '9A', '8B'], self::codes(CamelotKey::fromString('8A')->neighbours()));
    }

    #[Test]
    public function twelve_borders_one(): void
    {
        self::assertSame(['12A', '11A', '1A', '12B'], self::codes(CamelotKey::fromString('12A')->neighbours()));
        self::assertSame(['1B', '12B', '2B', '1A'], self::codes(CamelotKey::fromString('1B')->neighbours()));
    }

    #[Test]
    public function holds_its_number_and_letter(): void
    {
        $key = CamelotKey::fromString('10B');

        self::assertSame(10, $key->number());
        self::assertFalse($key->isMinor());
        self::assertTrue(CamelotKey::fromString('3A')->isMinor());
        self::assertSame('10B', $key->toString());
    }

    #[Test]
    #[DataProvider('illegalCodes')]
    public function rejects_codes_outside_1_to_12_or_A_B(string $code): void
    {
        $this->expectException(InvalidValue::class);
        $this->expectExceptionMessage(\sprintf('A Camelot code is 1 to 12 plus A or B, got "%s".', $code));

        CamelotKey::fromString($code);
    }

    /** @return iterable<array{string}> */
    public static function illegalCodes(): iterable
    {
        yield ['0A'];
        yield ['13B'];
        yield ['8C'];
        yield [''];
        yield ['08A'];
        yield ['8a'];
        yield [' 8A'];
        yield ["8A\n"];
    }

    /**
     * @param list<CamelotKey> $keys
     *
     * @return list<string>
     */
    private static function codes(array $keys): array
    {
        return array_map(static fn (CamelotKey $key): string => $key->toString(), $keys);
    }
}
