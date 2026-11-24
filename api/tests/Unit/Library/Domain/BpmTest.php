<?php

declare(strict_types=1);

namespace App\Tests\Unit\Library\Domain;

use App\Library\Domain\Bpm;
use App\Library\Domain\BpmWindow;
use App\Library\Domain\InvalidValue;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class BpmTest extends TestCase
{
    #[Test]
    public function window_is_ten_below_and_above_inclusive(): void
    {
        $window = new Bpm(110.0)->window();

        self::assertSame(100.0, $window->low);
        self::assertSame(120.0, $window->high);
    }

    #[Test]
    public function distance_is_absolute(): void
    {
        self::assertSame(2.5, new Bpm(110.0)->distanceTo(new Bpm(112.5)));
        self::assertSame(2.5, new Bpm(112.5)->distanceTo(new Bpm(110.0)));
        self::assertSame(112.5, new Bpm(112.5)->value);
    }

    #[Test]
    public function rejects_zero_and_negative(): void
    {
        foreach ([0.0, -1.0] as $value) {
            try {
                new Bpm($value);
                self::fail(\sprintf('%s BPM was accepted.', $value));
            } catch (InvalidValue $e) {
                self::assertSame(\sprintf('A BPM is above 0, got %s.', $value), $e->getMessage());
            }
        }
        self::assertSame(0.001, new Bpm(0.001)->value);
    }

    #[Test]
    public function a_window_cannot_be_upside_down(): void
    {
        self::assertSame(100.0, new BpmWindow(100.0, 100.0)->high);

        $this->expectException(InvalidValue::class);
        $this->expectExceptionMessage('A BPM window runs from low to high, got 120 to 100.');

        new BpmWindow(120.0, 100.0);
    }
}
