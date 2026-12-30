<?php

declare(strict_types=1);

namespace App\Tests\Unit\Library\Infrastructure\Fake\Sample;

use App\Library\Infrastructure\Fake\Sample\Dice;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class DiceTest extends TestCase
{
    #[Test]
    public function a_weighted_pick_without_any_weight_is_the_last_one(): void
    {
        self::assertSame('b', new Dice(1)->weighted(['a', 'b'], [0, 0]));
    }

    #[Test]
    public function a_weighted_pick_from_nothing_is_refused(): void
    {
        $this->expectExceptionMessage('Nothing to pick from.');

        new Dice(1)->weighted([], []);
    }
}
