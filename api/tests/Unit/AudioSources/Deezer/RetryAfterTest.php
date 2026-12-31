<?php

declare(strict_types=1);

namespace App\Tests\Unit\AudioSources\Deezer;

use App\AudioSources\Deezer\RetryAfter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class RetryAfterTest extends TestCase
{
    /** @return iterable<string, array{string, string}> at 2026-12-29 12:00:00.4 UTC */
    public static function values(): iterable
    {
        yield 'seconds' => ['120', '2026-12-29 12:02:00.4'];
        yield 'one second' => ['1', '2026-12-29 12:00:01.4'];
        yield 'a date' => ['Tue, 29 Dec 2026 12:30:00 GMT', '2026-12-29 12:30:00.4'];
        yield 'a date in the obsolete RFC 850 form' => ['Tuesday, 29-Dec-26 12:30:00 GMT', '2026-12-29 12:30:00.4'];
        yield 'a date in the obsolete asctime form' => ['Fri Jan  1 00:00:00 2027', '2027-01-01 00:00:00.4'];
        yield 'no header' => ['', '2026-12-29 12:01:00.4'];
        yield 'no wait at all' => ['0', '2026-12-29 12:01:00.4'];
        yield 'negative' => ['-5', '2026-12-29 12:01:00.4'];
        yield 'no whole number' => ['1.5', '2026-12-29 12:01:00.4'];
        yield 'words' => ['tomorrow', '2026-12-29 12:01:00.4'];
        yield 'a date that has passed' => ['Tue, 29 Dec 2026 11:59:00 GMT', '2026-12-29 12:01:00.4'];
        yield 'now' => ['Tue, 29 Dec 2026 12:00:00 GMT', '2026-12-29 12:01:00.4'];
        yield 'a week' => ['604800', '2027-01-05 12:00:00.4'];
        yield 'longer than a week' => ['604801', '2027-01-05 12:00:00.4'];
        yield 'more seconds than a number holds' => ['99999999999999999999', '2027-01-05 12:00:00.4'];
        yield 'a date years away' => ['Thu, 29 Dec 2033 12:00:00 GMT', '2027-01-05 12:00:00.4'];
    }

    #[Test]
    #[DataProvider('values')]
    public function it_is_the_moment_deezer_names_or_a_minute_from_now(string $value, string $moment): void
    {
        $now = new \DateTimeImmutable('2026-12-29 12:00:00.4', new \DateTimeZone('UTC'));

        self::assertEquals(new \DateTimeImmutable($moment, new \DateTimeZone('UTC')), RetryAfter::moment($value, $now));
    }

    #[Test]
    public function a_date_is_read_in_gmt_whatever_the_server_s_time_zone(): void
    {
        $zone = date_default_timezone_get();
        date_default_timezone_set('Europe/Helsinki');
        try {
            $moment = RetryAfter::moment('Tue, 29 Dec 2026 12:30:00 GMT', new \DateTimeImmutable('2026-12-29T14:00:00+02:00'));
        } finally {
            date_default_timezone_set($zone);
        }

        self::assertEquals(new \DateTimeImmutable('2026-12-29T12:30:00+00:00'), $moment);
    }
}
