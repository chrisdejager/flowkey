<?php

declare(strict_types=1);

namespace App\Library\Domain;

/**
 * A recording's release date as precise as the source gives it: "2019", "2019-03" or "2019-03-15". The precision is
 * kept, since it cannot be recovered from a full date (architecture, one-way door 5). A year or month sorts as its
 * first day.
 */
final readonly class ReleaseDate
{
    private const array PATTERNS = [
        'year' => '/^(\d{4})$/D',
        'month' => '/^(\d{4})-(\d{2})$/D',
        'day' => '/^(\d{4})-(\d{2})-(\d{2})$/D',
    ];

    private function __construct(private int $year, private int $month, private int $day, public ReleasePrecision $precision)
    {
    }

    public static function fromSourceString(string $raw): self
    {
        foreach (self::PATTERNS as $precision => $pattern) {
            if (1 === preg_match($pattern, $raw, $parts)) {
                [$year, $month, $day] = [(int) $parts[1], (int) ($parts[2] ?? 1), (int) ($parts[3] ?? 1)];
                if ($year > 0 && checkdate($month, $day, $year)) {
                    return new self($year, $month, $day, ReleasePrecision::from($precision));
                }
            }
        }

        throw new InvalidValue(\sprintf('A release date is YYYY, YYYY-MM or YYYY-MM-DD, got "%s".', $raw));
    }

    /** The inverse of date() and precision, for a date read back from storage. */
    public static function fromStored(string $date, ReleasePrecision $precision): self
    {
        return self::fromSourceString(substr($date, 0, self::length($precision)));
    }

    /** Negative when this one was released earlier, 0 on the same day, positive when later. */
    public function compareTo(self $other): int
    {
        return $this->date() <=> $other->date();
    }

    /** As a full date, YYYY-MM-DD: a year or month gives its first day. */
    public function date(): string
    {
        return \sprintf('%04d-%02d-%02d', $this->year, $this->month, $this->day);
    }

    public function year(): int
    {
        return $this->year;
    }

    /** As the source gave it. */
    public function toSourceString(): string
    {
        return substr($this->date(), 0, self::length($this->precision));
    }

    /** The length of "YYYY", "YYYY-MM" or "YYYY-MM-DD". */
    private static function length(ReleasePrecision $precision): int
    {
        return match ($precision) {
            ReleasePrecision::Year => 4,
            ReleasePrecision::Month => 7,
            ReleasePrecision::Day => 10,
        };
    }
}
