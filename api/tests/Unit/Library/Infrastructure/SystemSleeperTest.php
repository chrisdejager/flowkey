<?php

declare(strict_types=1);

namespace App\Tests\Unit\Library\Infrastructure;

use App\Library\Infrastructure\SystemSleeper;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class SystemSleeperTest extends TestCase
{
    #[Test]
    public function it_waits_the_seconds_asked(): void
    {
        $started = hrtime(true);

        new SystemSleeper()->sleep(1);

        self::assertGreaterThanOrEqual(1.0, (hrtime(true) - $started) / 1e9);
    }
}
