<?php

declare(strict_types=1);

namespace App\AudioSources\Deezer;

/**
 * When to ask again after a refusal: the Retry-After header in either of its HTTP forms, a number of seconds or a date
 * (RFC 9110: the usual form and the two obsolete ones a recipient still has to read). Without the header, or with a
 * value that names no moment to come, a minute from now; at most a week, so a nonsense value never stops the lookups
 * for good.
 */
final class RetryAfter
{
    public const int DEFAULT_SECONDS = 60;
    private const int MAX_SECONDS = 604_800;
    private const array DATES = ['D, d M Y H:i:s \G\M\T', 'l, d-M-y H:i:s \G\M\T', 'D M j H:i:s Y'];

    /** @param string $value the header, empty without one */
    public static function moment(string $value, \DateTimeImmutable $now): \DateTimeImmutable
    {
        $seconds = self::seconds($value, $now);

        return $now->modify(\sprintf('+%d seconds', $seconds > 0 ? min($seconds, self::MAX_SECONDS) : self::DEFAULT_SECONDS));
    }

    /** From $now; null when it is neither a number of seconds nor a date. */
    private static function seconds(string $value, \DateTimeImmutable $now): ?int
    {
        if (ctype_digit($value)) {
            return (int) $value;
        }
        foreach (self::DATES as $format) {
            $moment = \DateTimeImmutable::createFromFormat($format, $value, new \DateTimeZone('UTC'));
            if (false !== $moment) {
                return $moment->getTimestamp() - $now->getTimestamp();
            }
        }

        return null;
    }
}
