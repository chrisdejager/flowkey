<?php

declare(strict_types=1);

namespace App\Library\Infrastructure\Fake\Sample;

use Random\Engine\Xoshiro256StarStar;
use Random\Randomizer;

/**
 * The made-up library's only source of chance: a Randomizer on a seeded Xoshiro256** engine, which gives the same
 * numbers for the same seed on every platform and PHP version, so the same seed always makes the same library.
 */
final readonly class Dice
{
    private const string BASE62 = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz';

    private Randomizer $randomizer;

    public function __construct(int $seed)
    {
        $this->randomizer = new Randomizer(new Xoshiro256StarStar($seed));
    }

    public function int(int $min, int $max): int
    {
        return $this->randomizer->getInt($min, $max);
    }

    public function chance(float $probability): bool
    {
        return $this->randomizer->nextFloat() < $probability;
    }

    /** A number between $min and $max with three decimals, as Spotify's audio features have them. */
    public function decimal(float $min, float $max): float
    {
        return round($min + $this->randomizer->nextFloat() * ($max - $min), 3);
    }

    /**
     * @template T
     *
     * @param non-empty-list<T> $list
     *
     * @return T
     */
    public function pick(array $list): mixed
    {
        return $list[$this->randomizer->getInt(0, \count($list) - 1)];
    }

    /**
     * Picks by weight: $weights[$i] is how likely $list[$i] is, relative to the others.
     *
     * @template T
     *
     * @param list<T>         $list    not empty
     * @param list<int|float> $weights as many as $list
     *
     * @return T
     */
    public function weighted(array $list, array $weights): mixed
    {
        $rest = $this->randomizer->nextFloat() * array_sum($weights);
        foreach ($list as $i => $item) {
            $rest -= $weights[$i] ?? 0;
            if ($rest < 0) {
                return $item;
            }
        }

        return $list[\count($list) - 1] ?? throw new \LogicException('Nothing to pick from.');
    }

    /**
     * @template T
     *
     * @param list<T> $list
     *
     * @return list<T>
     */
    public function shuffled(array $list): array
    {
        return $this->randomizer->shuffleArray($list);
    }

    /** A Spotify-style id: 22 base-62 characters. */
    public function id(): string
    {
        return $this->characters(self::BASE62, 22);
    }

    /**
     * $length characters picked from $alphabet (single-byte characters only).
     *
     * @param non-empty-string $alphabet
     * @param positive-int     $length
     */
    public function characters(string $alphabet, int $length): string
    {
        return $this->randomizer->getBytesFromString($alphabet, $length);
    }
}
