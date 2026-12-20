<?php

declare(strict_types=1);

namespace App\Library\Infrastructure\Fake\Sample;

/**
 * The five rhythms of an Ecstatic Dance wave, in its order. A made-up track belongs to one, which sets its tempo (BPM,
 * within 88–130) and energy, so a set can rise from Flowing to Chaos and come down to Stillness.
 */
enum Rhythm: string
{
    case Flowing = 'Flowing';
    case Staccato = 'Staccato';
    case Chaos = 'Chaos';
    case Lyrical = 'Lyrical';
    case Stillness = 'Stillness';

    /** @return array{float, float} */
    public function tempo(): array
    {
        return match ($this) {
            self::Flowing => [96.0, 112.0],
            self::Staccato => [104.0, 120.0],
            self::Chaos => [114.0, 130.0],
            self::Lyrical => [100.0, 118.0],
            self::Stillness => [88.0, 100.0],
        };
    }

    /** @return array{float, float} */
    public function energy(): array
    {
        return match ($this) {
            self::Flowing => [0.35, 0.6],
            self::Staccato => [0.55, 0.78],
            self::Chaos => [0.72, 0.96],
            self::Lyrical => [0.42, 0.62],
            self::Stillness => [0.05, 0.3],
        };
    }

    /** Its share of a set. */
    public function share(): float
    {
        return match ($this) {
            self::Flowing => 0.22,
            self::Staccato, self::Chaos, self::Stillness => 0.2,
            self::Lyrical => 0.18,
        };
    }

    /** Whether a set's energy still rises in this part of the wave (up to the peak), or sinks after it. */
    public function rises(): bool
    {
        return \in_array($this, [self::Flowing, self::Staccato, self::Chaos], true);
    }
}
